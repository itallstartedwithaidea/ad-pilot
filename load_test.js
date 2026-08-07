import http from 'k6/http';
import { check, group, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8081';
// GitHub Actions sets CI=true; shared runners are slower than local Sail.
const IS_CI = String(__ENV.CI || '').toLowerCase() === 'true' || String(__ENV.K6_CI || '') === '1';

const PING_P95_MS = IS_CI ? 2000 : 200;
const LOGIN_P95_MS = IS_CI ? 3000 : 800;
const FAIL_RATE = IS_CI ? 'rate<0.05' : 'rate<0.01';

export const options = {
  stages: IS_CI
    ? [
        { duration: '10s', target: 5 },
        { duration: '20s', target: 10 },
        { duration: '10s', target: 0 },
      ]
    : [
        { duration: '15s', target: 10 },
        { duration: '30s', target: 20 },
        { duration: '10s', target: 0 },
      ],
  thresholds: {
    http_req_failed: [FAIL_RATE],
    'http_req_duration{name:ping}': [`p(95)<${PING_P95_MS}`],
    'http_req_duration{name:admin_login}': [`p(95)<${LOGIN_P95_MS}`],
  },
};

export default function () {
  group('Baseline Test — /up', () => {
    // Framework health endpoint (no session/DB). /ping is an alias with the same guarantee.
    const res = http.get(`${BASE_URL}/up`, {
      tags: { name: 'ping' },
    });

    check(res, {
      'ping status is 200': (r) => r.status === 200,
      [`ping latency < ${PING_P95_MS}ms`]: (r) => r.timings.duration < PING_P95_MS,
    });
  });

  group('App Page Test — /admin/login', () => {
    const res = http.get(`${BASE_URL}/admin/login`, {
      tags: { name: 'admin_login' },
    });

    check(res, {
      'admin login status is 200': (r) => r.status === 200,
      [`admin login latency < ${LOGIN_P95_MS}ms`]: (r) => r.timings.duration < LOGIN_P95_MS,
    });
  });

  sleep(IS_CI ? 1.5 : 1);
}
