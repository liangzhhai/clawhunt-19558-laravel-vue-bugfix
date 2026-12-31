'use strict';
/**
 * Independently designed verifier for p19558 (10 checks).
 * Usage: P19558_BASE=<base-url> node verifier/run.js
 * Environment: Node 22 CLI, built-in modules only (no npm install).
 * Asserts only the public HTTP contract plus static front-end contract.
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.join(__dirname, '..');
const base = process.env.P19558_BASE || 'http://127.0.0.1:8765';
const servicePath = path.join(root, 'workspace/app/Services/ClaimService.php');
const boardPath = path.join(root, 'workspace/resources/js/ClaimBoard.vue');
const verifierSha = crypto.createHash('sha256').update(fs.readFileSync(__filename)).digest('hex');

async function api(p, opts = {}) {
  const r = await fetch(base + p, opts);
  let j = null;
  try { j = await r.json(); } catch (e) { /* non-JSON response */ }
  return { status: r.status, body: j };
}
async function reset() { return api('/api/reset', { method: 'POST' }); }
function post(p, body, headers = {}) {
  return api(p, { method: 'POST', headers: { 'Content-Type': 'application/json', ...headers },
                  body: JSON.stringify(body) });
}
async function claim(id, agent, rid, headers) {
  return post('/api/tasks/' + id + '/claim', { agent_id: agent, request_id: rid }, headers);
}

const checks = [];
let chain = Promise.resolve();
function check(id, name, fn) {
  chain = chain.then(async () => {
    let ok = false;
    try { ok = !!(await fn()); } catch (e) { ok = false; }
    checks.push([id, name, ok]);
    console.log((ok ? 'PASS' : 'FAIL') + ' ' + id + ' ' + name);
  });
}

check('F1', 'claim a pending task succeeds', async () => {
  await reset();
  const r = await claim(1, 'agent-A', 'r1');
  const g = await api('/api/tasks');
  const t = (g.body.tasks || []).find(x => x.id === 1);
  return r.body.ok === true && r.body.status === 'assigned' && t && t.status === 'assigned';
});

check('F2', 'second claim on same task rejected with task_not_available', async () => {
  await reset();
  await claim(1, 'agent-A', 'r2a');
  const r = await claim(1, 'agent-B', 'r2b');
  const g = await api('/api/tasks');
  return r.body.ok === false && r.body.error === 'task_not_available'
      && (g.body.claims || []).length === 1;
});

check('F3', 'state machine rejects completed and cancelled', async () => {
  await reset();
  const a = await claim(4, 'agent-A', 'r3a');
  const b = await claim(5, 'agent-B', 'r3b');
  return a.body.ok === false && b.body.ok === false
      && a.body.error === 'task_not_available' && b.body.error === 'task_not_available';
});

check('F4', 'replaying the same request id returns the same record once', async () => {
  await reset();
  const a = await claim(2, 'agent-A', 'same-key');
  const b = await claim(2, 'agent-A', 'same-key');
  const g = await api('/api/tasks');
  return a.body.ok === true && b.body.ok === true
      && a.body.request_id === b.body.request_id
      && (g.body.claims || []).filter(c => c.request_id === 'same-key').length === 1;
});

check('F5', 'result contract contains required fields and error field', async () => {
  await reset();
  const ok = await claim(3, 'agent-A', 'r5');
  const bad = await claim(999, 'agent-A', 'r5b');
  return ['ok', 'task_id', 'agent_id', 'request_id', 'status'].every(k => k in ok.body)
      && ok.body.ok === true && bad.status === 404 && bad.body.ok === false
      && 'error' in bad.body;
});

check('C1', '25 concurrent claims: exactly one succeeds', async () => {
  await reset();
  const rs = await Promise.all(Array.from({ length: 25 }, (_, i) =>
    claim(1, 'agent-' + i, 'c1-' + i)));
  const n = rs.filter(r => r.body && r.body.ok === true).length;
  const g = await api('/api/tasks');
  const persisted = (g.body.claims || []).filter(c => c.task_id === 1).length;
  console.log('  C1 observed successful claims = ' + n + ' (expected 1)');
  console.log('  C1 persisted claims for task 1 = ' + persisted);
  return n === 1 && persisted === 1;
});

check('D1', 'unknown task rejected and persistence operations present', async () => {
  await reset();
  const unknown = await claim(999, 'agent-A', 'd1-unknown');
  const src = fs.readFileSync(servicePath, 'utf8');
  const persisted = /file_put_contents|fwrite|rename|flock/.test(src);
  return unknown.body.ok === false && unknown.body.error === 'unknown_task' && persisted;
});

check('B1', 'regression: distinct agents claim distinct tasks and filter works', async () => {
  await reset();
  const a = await claim(1, 'agent-A', 'b1a');
  const b = await claim(2, 'agent-B', 'b1b');
  const g = await api('/api/tasks');
  const f = await api('/api/tasks?status=pending');
  return a.body.ok === true && b.body.ok === true
      && (g.body.claims || []).length === 2 && (g.body.tasks || []).length === 5
      && f.body.count === 1;
});

check('B2', 'regression: read model, ownership check and complete transition', async () => {
  await reset();
  await claim(1, 'agent-A', 'b2');
  const g = await api('/api/tasks');
  const t = (g.body.tasks || []).find(x => x.id === 1);
  const wrong = await post('/api/tasks/1/complete', { agent_id: 'agent-B' });
  const right = await post('/api/tasks/1/complete', { agent_id: 'agent-A' });
  const g2 = await api('/api/tasks');
  const t2 = (g2.body.tasks || []).find(x => x.id === 1);
  return t && t.status === 'assigned' && t.assigned_to === 'agent-A'
      && wrong.body.ok === false && wrong.body.error === 'not_owner'
      && right.body.ok === true && t2.status === 'completed';
});

check('I1', 'interaction: Vue board sends stable request id and surfaces conflicts', async () => {
  const jsx = fs.readFileSync(boardPath, 'utf8');
  const code = jsx.split('\n').filter(l => !/^\s*(\/\/|\*|\/\*)/.test(l)).join('\n');
  return code.includes("'X-Request-Id':")
      && code.includes("=== 'task_not_available'")
      && code.includes('fetch(')
      && /<script setup|defineComponent|createApp/.test(code);
});

chain.then(() => {
  const pass = checks.filter(c => c[2] === true).length;
  console.log('SCORE ' + pass + '/10');
  console.log('service = workspace/app/Services/ClaimService.php');
  console.log('verifier_sha256 = ' + verifierSha);
  if (pass < 10) process.exitCode = 1;
});
