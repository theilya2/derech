// Publish an over-the-air update with the same settings as the APK builds.
//
//   npm run ota:passenger -- "message"
//   npm run ota:driver -- "message"
//
// `eas update` does not read the `env` of eas.json build profiles, so an
// update published without these values points the app at localhost.
// This script copies them from the matching build profile.
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const variant = process.argv[2];
const message = process.argv.slice(3).join(' ') || `${variant} update`;
if (!['passenger', 'driver'].includes(variant)) {
  console.error('Usage: node scripts/ota.mjs passenger|driver "message"');
  process.exit(1);
}

const { build } = JSON.parse(readFileSync(new URL('../eas.json', import.meta.url), 'utf8'));
const envOf = (name) => {
  const p = build[name];
  return { ...(p.extends ? envOf(p.extends) : {}), ...(p.env ?? {}) };
};
const profile = build[`${variant}-test`];
const env = { ...process.env, ...envOf(`${variant}-test`) };

for (const key of ['EXPO_PUBLIC_API_URL', 'EXPO_PUBLIC_REVERB_APP_KEY', 'EXPO_PUBLIC_APP_VARIANT']) {
  if (!env[key]) {
    console.error(`Missing ${key} in eas.json profile ${variant}-test`);
    process.exit(1);
  }
}
console.log(`Publishing to channel "${profile.channel}" with API ${env.EXPO_PUBLIC_API_URL}`);

const args = ['eas-cli', 'update', '--channel', profile.channel, '--environment', profile.environment ?? 'preview', '--message', message, '--non-interactive'];
// With shell: true (needed for npx on Windows) arguments are joined into one
// command line, so quote them or a message with spaces splits apart.
const win = process.platform === 'win32';
const r = spawnSync('npx', win ? args.map((a) => JSON.stringify(a)) : args, { env, stdio: 'inherit', shell: win });
process.exit(r.status ?? 1);
