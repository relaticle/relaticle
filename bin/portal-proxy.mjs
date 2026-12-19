// Serves an Amp portal the way production nginx serves the app (see Dockerfile): /reverb/* goes to
// Reverb without the prefix, the rest to the app, because a portal cannot reach a second portal host.

import { execFileSync, spawn } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import http from 'node:http';
import net from 'node:net';

const lsof = (args) => {
    try {
        return execFileSync('lsof', args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
    } catch {
        return '';
    }
};

// `php -S` forks its workers, and they outlive a killed `artisan serve` holding the port.
const killServerOn = (port) => {
    for (const pid of lsof(['-t', `-iTCP:${port}`, '-sTCP:LISTEN']).split('\n').filter(Boolean)) {
        const cwd = lsof(['-a', '-p', pid, '-d', 'cwd', '-Fn']).match(/^n(.*)$/m)?.[1] ?? '';
        const inCheckout = cwd === process.cwd() || cwd.startsWith(`${process.cwd()}/`);
        if (inCheckout && /\bphp/.test(lsof(['-a', '-p', pid, '-d', 'txt', '-Fn']).match(/^n(.*)$/m)?.[1] ?? '')) {
            try {
                process.kill(Number(pid), 'SIGKILL');
            } catch {}
        }
    }
};

const portFile = 'storage/framework/portal-app.port';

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
    try {
        killServerOn(Number(readFileSync(portFile, 'utf8')));
    } catch {}

    const port = await freePort();
    writeFileSync(portFile, String(port));
    const app = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'], {
        stdio: 'inherit',
    });

    app.on('exit', (code) => {
        killServerOn(port);
        process.exit(code ?? 1);
    });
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

// The Mac sets PORTAL_HOST to loopback: Amp's portal reaches it there, and the dev logins stay off the network.
server.listen(Number(process.env.PORT), process.env.PORTAL_HOST || '0.0.0.0');
