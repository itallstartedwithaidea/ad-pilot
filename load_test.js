import http from 'k6/http';
import { check, group, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8081';

export const options = {
  stages: [
    { duration: '15s', target: 10 },
    { duration: '30s', target: 20 },
    { duration: '10s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{name:ping}': ['p(95)<200'],
    'http_req_duration{name:admin_login}': ['p(95)<800'],
  },
};

export default function () {
  group('Baseline Test — /ping', () => {
    const res = http.get(`${BASE_URL}/ping`, {
      tags: { name: 'ping' },
    });

    check(res, {
      'ping status is 200': (r) => r.status === 200,
      'ping latency < 200ms': (r) => r.timings.duration < 200,
    });
  });

  group('App Page Test — /admin/login', () => {
    const res = http.get(`${BASE_URL}/admin/login`, {
      tags: { name: 'admin_login' },
    });

    check(res, {
      'admin login status is 200': (r) => r.status === 200,
      'admin login latency < 800ms': (r) => r.timings.duration < 800,
    });
  });

  sleep(1);
}
