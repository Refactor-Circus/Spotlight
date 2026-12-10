/**
 * Stamps the client with what it was generated and built from: writes the
 * SHA-256 of ../openapi.json and of every file under src/ and dist/, with
 * line endings normalized to LF, to generated.sha256 in the `sha256sum`
 * format (`<hash>  <path from the package root>`).
 *
 * tests/Feature/ClientTest.php checks the stamp against the committed files,
 * so a client left behind openapi.json, or a generated file edited by hand,
 * fails `composer test` without Node.
 *
 * Run as the last step of `npm run generate` (`composer client:generate`).
 */
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const client = dirname(dirname(fileURLToPath(import.meta.url)));
const root = dirname(client);

/** Every file under a folder, depth first. */
function files(folder) {
  return readdirSync(folder, { withFileTypes: true }).flatMap((entry) => {
    const path = join(folder, entry.name);

    return entry.isDirectory() ? files(path) : [path];
  });
}

const paths = [join(root, 'openapi.json'), ...files(join(client, 'src')), ...files(join(client, 'dist'))]
  .map((path) => relative(root, path).split(sep).join('/'))
  .sort();

const lines = paths.map((path) => {
  const contents = readFileSync(join(root, path), 'utf8').replaceAll('\r\n', '\n');

  return `${createHash('sha256').update(contents).digest('hex')}  ${path}`;
});

writeFileSync(join(client, 'generated.sha256'), `${lines.join('\n')}\n`);

console.log(`Stamped client/generated.sha256 (${paths.length} files)`);
