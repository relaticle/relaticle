// Serves an Amp portal the way production nginx serves the app (see Dockerfile): /reverb/* goes to
// Reverb without the prefix, the rest to the app, because a portal cannot reach a second portal host.

import { spawn } from 'node:child_process';
import http from 'node:http';
import net from 'node:net';

const freePort = () =>
    new Promise((resolve, reject) => {
        const probe = net.createServer().on('error', reject);
        probe.listen(0, '127.0.0.1', () => {
            const { port } = probe.address();
            probe.close(() => resolve(port));
        });
    });

// Without APP_PORT this proxy owns `php artisan serve`, so worktrees on one Mac never share a port.
const serveApp = async () => {
    const port = await freePort();
    const app = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'], {
        stdio: 'inherit',
    });

    app.on('exit', (code) => process.exit(code ?? 1));
    for (const signal of ['SIGINT', 'SIGTERM']) {
        process.on(signal, () => app.kill(signal));
    }

    return port;
};

const appPort = process.env.APP_PORT ? Number(process.env.APP_PORT) : await serveApp();
const reverbPort = Number(process.env.REVERB_PORT);

const upstreamFor = (url) =>
    url.startsWith('/reverb/')
        ? { port: reverbPort, path: url.slice('/reverb'.length) }
        : { port: appPort, path: url };

const server = http.createServer((request, response) => {
    const { port, path } = upstreamFor(request.url);

    const upstream = http.request(
        { host: '127.0.0.1', port, path, method: request.method, headers: request.headers },
        (upstreamResponse) => {
            response.writeHead(upstreamResponse.statusCode, upstreamResponse.headers);
            upstreamResponse.pipe(response);
        },
    );

    upstream.on('error', () => {
        if (!response.headersSent) {
            response.writeHead(502, { 'content-type': 'text/plain' });
        }
        response.end(`Nothing is listening on port ${port} yet.\n`);
    });

    request.pipe(upstream);
});

server.on('upgrade', (request, socket, head) => {
    const { port, path } = upstreamFor(request.url);
    const upstream = net.connect(port, '127.0.0.1');

    upstream.on('connect', () => {
        const headerLines = [];
        for (let index = 0; index < request.rawHeaders.length; index += 2) {
            headerLines.push(`${request.rawHeaders[index]}: ${request.rawHeaders[index + 1]}`);
        }

        upstream.write(`${request.method} ${path} HTTP/1.1\r\n${headerLines.join('\r\n')}\r\n\r\n`);
        upstream.write(head);
        upstream.pipe(socket).pipe(upstream);
    });

    upstream.on('error', () => socket.destroy());
    socket.on('error', () => upstream.destroy());
});

server.listen(Number(process.env.PORT), '0.0.0.0');
