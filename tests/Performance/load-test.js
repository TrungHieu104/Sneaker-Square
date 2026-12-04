import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  vus: 50,
  duration: '30s',
  thresholds: {
    http_req_duration: ['p(95)<2000'], // NFR3: p95 <= 2s
    http_req_failed: ['rate<0.01'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export default function () {
  const listRes = http.get(`${BASE_URL}/san-pham`);
  check(listRes, {
    'shop status 200': (r) => r.status === 200,
  });

  sleep(1);

  const homeRes = http.get(`${BASE_URL}/`);
  check(homeRes, {
    'home status 200': (r) => r.status === 200,
  });

  sleep(1);
}
