import { createHash, timingSafeEqual } from 'node:crypto';
import http from 'node:http';
import { Readable } from 'node:stream';
import { pipeline } from 'node:stream/promises';

const { PORT = '8080', PROJECT_ID, RELAY_SECRET, LOCAL_TOKEN } = process.env;

if (!PROJECT_ID || !RELAY_SECRET) {
    throw new Error('PROJECT_ID and RELAY_SECRET are required');
}

const GOOGLE = 'https://aiplatform.googleapis.com/v1';
const GOOGLE_MODEL_LIST = 'https://aiplatform.googleapis.com/v1beta1/publishers/google/models?pageSize=300';
const METADATA_TOKEN = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token';

const sha256 = (value) => createHash('sha256').update(value).digest();
const secretHash = sha256(RELAY_SECRET);

let cachedToken = { value: LOCAL_TOKEN, expiresAt: LOCAL_TOKEN ? Infinity : 0 };

async function accessToken() {
    if (Date.now() < cachedToken.expiresAt) {
        return cachedToken.value;
    }

    const response = await fetch(METADATA_TOKEN, { headers: { 'Metadata-Flavor': 'Google' } });

    if (!response.ok) {
        throw new Error(`metadata server answered ${response.status}`);
    }

    const { access_token: value, expires_in: seconds } = await response.json();
    cachedToken = { value, expiresAt: Date.now() + (seconds - 120) * 1000 };

    return value;
}

function googleUrl(method, { pathname, search }) {
    if (method === 'POST' && pathname === '/v1/interactions') {
        return `${GOOGLE}/projects/${PROJECT_ID}/locations/global/interactions${search}`;
    }

    if (method === 'GET' && pathname === '/v1/models') {
        return GOOGLE_MODEL_LIST;
    }

    const model = pathname.match(/^\/v1\/models\/(gemini-[a-z0-9.-]+)$/)?.[1];

    return method === 'GET' && model ? `${GOOGLE}/publishers/google/models/${model}` : null;
}

// Agent Platform does not say which models chat, and the app drops a model without `generateContent`.
function publicModelList({ publisherModels = [] }) {
    return {
        models: publisherModels.map(({ name }) => ({
            name: name.replace('publishers/google/', ''),
            supportedGenerationMethods: ['generateContent'],
        })),
    };
}

function fail(response, code, message) {
    response.writeHead(code, { 'content-type': 'application/json' });
    response.end(JSON.stringify({ error: { code, message } }));
}

async function relay(request, response) {
    if (!timingSafeEqual(sha256(request.headers['x-goog-api-key'] ?? ''), secretHash)) {
        return fail(response, 401, 'Invalid relay key');
    }

    const url = googleUrl(request.method, new URL(request.url, 'http://relay'));

    if (!url) {
        return fail(response, 404, 'Not found');
    }

    const abort = new AbortController();
    response.on('close', () => abort.abort());

    const answer = await fetch(url, {
        method: request.method,
        headers: {
            authorization: `Bearer ${await accessToken()}`,
            'content-type': 'application/json',
            'x-goog-user-project': PROJECT_ID,
        },
        body: request.method === 'POST' ? Readable.toWeb(request) : undefined,
        duplex: 'half',
        signal: abort.signal,
    });

    if (answer.ok && url === GOOGLE_MODEL_LIST) {
        const list = JSON.stringify(publicModelList(await answer.json()));
        response.writeHead(200, { 'content-type': 'application/json' });
        response.end(list);

        return;
    }

    response.writeHead(answer.status, { 'content-type': answer.headers.get('content-type') ?? 'application/json' });
    await pipeline(Readable.fromWeb(answer.body), response);
}

http.createServer((request, response) => {
    relay(request, response).catch((error) => {
        if (response.destroyed) {
            return;
        }

        console.error(error.name, error.cause?.code ?? error.message);
        response.headersSent ? response.destroy() : fail(response, 502, 'The relay could not reach Google');
    });
}).listen(Number(PORT));
