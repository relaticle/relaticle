// Builds the Pagefind bundle from the records `php artisan docs:search-records` writes.
// Usage: node packages/Cloud/bin/build-docs-search.mjs <output dir> [records dir]

import { readdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import * as pagefind from 'pagefind';

const [outputPath, recordsPath = 'storage/app/docs-search'] = process.argv.slice(2);

if (!outputPath) {
    console.error('✗ usage: build-docs-search.mjs <output dir> [records dir]');
    process.exit(1);
}

const fail = async (message) => {
    console.error(`✗ ${message}`);
    await pagefind.close();
    process.exit(1);
};

const files = (await readdir(recordsPath)).filter((file) => /^records-[a-z]{2}\.json$/.test(file)).sort();

if (files.length === 0) {
    console.error(`✗ no records-*.json in ${recordsPath}`);
    process.exit(1);
}

const { index, errors } = await pagefind.createIndex({ includeCharacters: '_-.$' });

if (!index) {
    await fail(errors.join(', '));
}

let count = 0;

for (const file of files) {
    const records = JSON.parse(await readFile(join(recordsPath, file), 'utf8'));

    for (const record of records) {
        const response = await index.addCustomRecord(record);

        if (response.errors.length > 0) {
            await fail(`${record.url}: ${response.errors.join(', ')}`);
        }

        count++;
    }
}

const written = await index.writeFiles({ outputPath });

if (written.errors.length > 0) {
    await fail(written.errors.join(', '));
}

await pagefind.close();

console.log(`✓ indexed ${count} records from ${files.length} locales into ${written.outputPath}`);
