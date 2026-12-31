'use strict';
/** Apply the reference implementation onto the initial workspace. */
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');
const jobs = [
  ['reference/ClaimService.php', 'workspace/app/Services/ClaimService.php'],
  ['reference/ClaimBoard.vue', 'workspace/resources/js/ClaimBoard.vue'],
];
for (const [src, dst] of jobs) {
  fs.copyFileSync(path.join(root, src), path.join(root, dst));
  console.log('applied ' + src + ' -> ' + dst);
}
