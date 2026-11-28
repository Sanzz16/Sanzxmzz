'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const Module = require('node:module');

const state = { calls: [], stored: ['currentStreak', '2', 'longestStreak', '4', 'lastActiveDate', '2026-11-27', 'activeDays', '9', 'timezone', 'Asia/Jakarta', 'updatedAt', '1000'] };
const fakeUtil = {
  lower: (value) => String(value).toLowerCase(),
  ipOf: () => '127.0.0.1',
  body: (req) => req.body || {},
  auth: async () => ({ user: { username: 'Alice' } }),
  send: (res, status, body) => { res.statusCode = status; res.body = body; return res; },
  fail: (res, status, error, extra) => { res.statusCode = status; res.body = { ok: false, error, ...(extra || {}) }; return res; },
  cmd: async (...args) => {
    state.calls.push(args);
    if (args[0] === 'HGETALL') return state.stored;
    if (args[0] === 'INCR') return 1;
    if (args[0] === 'EVAL') return state.stored;
    return 'OK';
  },
};
const originalLoad = Module._load;
Module._load = function (request, parent, isMain) {
  if (request === '../util' && parent?.filename.endsWith('/server/lib/handlers/streak.js')) return fakeUtil;
  return originalLoad(request, parent, isMain);
};
const handler = require('../lib/handlers/streak');
Module._load = originalLoad;

function response() { return {}; }

test('timezone helpers return calendar dates and reject invalid zones', () => {
  assert.equal(handler.todayInTimezone('Asia/Jakarta', new Date('2026-11-28T00:00:00Z')), '2026-11-28');
  assert.equal(handler.previousDate('2026-01-01'), '2025-12-31');
  assert.equal(handler.todayInTimezone('Not/AZone'), null);
});

test('GET streak requires auth and returns only aggregate streak data', async () => {
  const res = response();
  await handler({ method: 'GET', headers: {} }, res);
  assert.equal(res.statusCode, 200);
  assert.deepEqual(res.body.streak, {
    currentStreak: 2,
    longestStreak: 4,
    lastActiveDate: '2026-11-27',
    activeDays: 9,
    timezone: 'Asia/Jakarta',
    updatedAt: 1000,
  });
});

test('POST streak validates timezone and uses atomic EVAL plus a date event key', async () => {
  state.calls.length = 0;
  const invalid = response();
  await handler({ method: 'POST', body: { timezone: 'Nope/Invalid' }, headers: {} }, invalid);
  assert.equal(invalid.statusCode, 400);
  assert.equal(invalid.body.code, 'invalid_timezone');

  const valid = response();
  await handler({ method: 'POST', body: { timezone: 'Asia/Jakarta' }, headers: {} }, valid);
  assert.equal(valid.statusCode, 200);
  const evalCall = state.calls.find((call) => call[0] === 'EVAL');
  assert.ok(evalCall, 'streak write must use Redis EVAL');
  assert.equal(evalCall[3], 'streak:alice');
  assert.match(evalCall[4], /^streak:event:alice:\d{4}-\d{2}-\d{2}$/);
});

test('unsupported methods are rejected', async () => {
  const res = response();
  await handler({ method: 'DELETE', headers: {} }, res);
  assert.equal(res.statusCode, 405);
  assert.equal(res.body.code, 'method_not_allowed');
});
