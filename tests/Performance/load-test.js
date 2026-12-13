import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  vus: Number(__ENV.VUS || 50),
  duration: __ENV.DURATION || '30s',
  thresholds: {
    http_req_duration: ['p(95)<2000'], // NFR3: p95 <= 2s
    'http_req_duration{page:listing}': ['p(95)<2000'],
    'http_req_duration{page:detail}': ['p(95)<2000'],
    http_req_failed: ['rate<0.01'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

// NFR3 covers the listing and the product page, so each visit opens one of
// the products the listing links to, as a shopper would.
export default function () {
  const listRes = http.get(`${BASE_URL}/san-pham`, { tags: { page: 'listing' } });
  check(listRes, {
    'shop status 200': (r) => r.status === 200,
  });

  const slugs = [...new Set([...String(listRes.body).matchAll(/\/san-pham\/([a-z0-9-]+)"/g)].map((m) => m[1]))];

  sleep(1);

  if (slugs.length > 0) {
    const slug = slugs[Math.floor(Math.random() * slugs.length)];
    const detailRes = http.get(`${BASE_URL}/san-pham/${slug}`, { tags: { page: 'detail' } });
    check(detailRes, {
      'detail status 200': (r) => r.status === 200,
    });

    sleep(1);
  }

  const homeRes = http.get(`${BASE_URL}/`, { tags: { page: 'home' } });
  check(homeRes, {
    'home status 200': (r) => r.status === 200,
  });

  sleep(1);
}
