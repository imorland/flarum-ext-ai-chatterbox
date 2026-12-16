const path = require('path');
const fs = require('fs');

const config = require('@flarum/jest-config')({});

// The shared config doesn't map imports from other extensions. The real path,
// as Jest won't follow Composer's symlink to a local checkout.
const ai = fs.realpathSync(path.resolve(__dirname, '../vendor/flarum/ai/js/src'));

config.roots.push(ai);
config.moduleNameMapper['^ext:flarum/ai/(.*)$'] = path.join(ai, '$1');

module.exports = config;
