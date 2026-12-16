/*global __dirname, process, require */
/*eslint-disable no-console -- console needed for CLI output */

const { cpSync, mkdirSync, statSync } = require('node:fs');
const path = require('node:path');

/**
 * Copy dependency assets from root node_modules
 * into the flpbeta theme.
 *
 * @param {string} fromRelPath Relative source path
 * @param {string} toRelPath Relative destination path
 */
function copy(fromRelPath, toRelPath) {
  const root = process.env.VUFIND_HOME ||
    path.resolve(__dirname, '../../..');

  const fromPath = path.join(root, fromRelPath);
  const toPath = path.join(__dirname, '..', toRelPath);

  console.log(`> ${toRelPath}`);

  if (!statSync(fromPath).isDirectory()) {
    throw new Error(`Expected directory: ${fromPath}`);
  }

  mkdirSync(toPath, { recursive: true });

  cpSync(fromPath, toPath, {
    recursive: true,
    force: true
  });
}

console.log('Copying flpbeta dependencies...');

// Font Awesome 7 Pro webfonts
copy(
  'node_modules/@fortawesome/fontawesome-pro/webfonts',
  'css/vendor/font-awesome/webfonts'
);

console.log('= Done copying flpbeta dependencies.');
