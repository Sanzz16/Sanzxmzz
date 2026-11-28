'use strict';
const U = require('../util');

const RATE_LIMIT = 30;
const RATE_WINDOW_SECONDS = 60 * 60;
const EVENT_TTL_SECONDS = 60 * 60 * 24 * 400;

function todayInTimezone(timeZone, now = new Date()) {
  if (typeof timeZone !== 'string' || timeZone.length < 1 || timeZone.length > 64) return null;
  try {
    const parts = new Intl.DateTimeFormat('en-US', {
      timeZone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).formatToParts(now);
    const values = Object.fromEntries(parts.filter((part) => part.type !== 'literal').map((part) => [part.type, part.value]));
    const date = `${values.year}-${values.month}-${values.day}`;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return null;
    return date;
  } catch {
    return null;
  }
}

function previousDate(date) {
  const value = new Date(`${date}T00:00:00Z`);
  value.setUTCDate(value.getUTCDate() - 1);
  return value.toISOString().slice(0, 10);
}

function rateKey(ip) { return `rate:streak:${ip}`; }
function streakKey(username) { return `streak:${U.lower(username)}`; }
function eventKey(username, date) { return `streak:event:${U.lower(username)}:${date}`; }

async function limited(req, res) {
  const key = rateKey(U.ipOf(req));
  const count = Number(await U.cmd('INCR', key));
  if (count === 1) await U.cmd('EXPIRE', key, String(RATE_WINDOW_SECONDS));
  if (!Number.isFinite(count) || count > RATE_LIMIT) {
    U.fail(res, 429, 'Terlalu banyak permintaan streak. Coba lagi nanti.', { code: 'rate_limited' });
    return false;
  }
  return true;
}

function parseHash(values) {
  const result = {};
  for (let i = 0; i + 1 < values.length; i += 2) result[values[i]] = values[i + 1];
  return {
    currentStreak: Number(result.currentStreak || 0),
    longestStreak: Number(result.longestStreak || 0),
    lastActiveDate: result.lastActiveDate || '',
    activeDays: Number(result.activeDays || 0),
    timezone: result.timezone || 'UTC',
    updatedAt: Number(result.updatedAt || 0),
  };
}

async function read(req, res, user) {
  const values = await U.cmd('HGETALL', streakKey(user.username));
  return U.send(res, 200, { ok: true, streak: parseHash(Array.isArray(values) ? values : []) });
}

async function record(req, res, user) {
  const input = U.body(req);
  const timezone = typeof input.timezone === 'string' ? input.timezone.trim() : '';
  const today = todayInTimezone(timezone);
  if (!today) return U.fail(res, 400, 'Timezone IANA tidak valid.', { code: 'invalid_timezone' });
  if (!(await limited(req, res))) return undefined;

  const previous = previousDate(today);
  const script = `
    if redis.call('EXISTS', KEYS[2]) == 1 then
      return redis.call('HGETALL', KEYS[1])
    end
    local current = tonumber(redis.call('HGET', KEYS[1], 'currentStreak') or '0')
    local longest = tonumber(redis.call('HGET', KEYS[1], 'longestStreak') or '0')
    local active = tonumber(redis.call('HGET', KEYS[1], 'activeDays') or '0')
    local last = redis.call('HGET', KEYS[1], 'lastActiveDate') or ''
    if last == ARGV[1] then
      current = math.max(current, 1)
    elseif last == ARGV[2] then
      current = current + 1
    else
      current = 1
    end
    active = active + 1
    longest = math.max(longest, current)
    redis.call('HSET', KEYS[1], 'currentStreak', current, 'longestStreak', longest, 'lastActiveDate', ARGV[1], 'activeDays', active, 'timezone', ARGV[3], 'updatedAt', ARGV[4])
    redis.call('SET', KEYS[2], '1', 'EX', ARGV[5])
    return redis.call('HGETALL', KEYS[1])
  `;
  const values = await U.cmd('EVAL', script, '2', streakKey(user.username), eventKey(user.username, today), today, previous, timezone, String(Date.now()), String(EVENT_TTL_SECONDS));
  return U.send(res, 200, { ok: true, streak: parseHash(Array.isArray(values) ? values : []) });
}

module.exports = async (req, res) => {
  if (req.method !== 'GET' && req.method !== 'POST') return U.fail(res, 405, 'Method tidak didukung.', { code: 'method_not_allowed' });
  const session = await U.auth(req, res);
  if (!session) return undefined;
  try {
    if (req.method === 'GET') return read(req, res, session.user);
    return record(req, res, session.user);
  } catch (error) {
    console.error('streak handler failed', error);
    return U.fail(res, 503, 'Layanan streak sedang tidak tersedia.', { code: 'streak_unavailable' });
  }
}

module.exports.todayInTimezone = todayInTimezone;
module.exports.previousDate = previousDate;
