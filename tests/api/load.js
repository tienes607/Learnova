import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate } from 'k6/metrics';

const contractFailures = new Rate('contract_failures');
const baseUrl = __ENV.BASE_URL || 'http://localhost:8080';

export const options = {
    vus: 3,
    duration: '10s',
    thresholds: {
        contract_failures: ['rate==0'],
        http_req_duration: ['p(95)<1500'],
        http_req_failed: ['rate==0'],
    },
};

export default function () {
    const response = http.get(baseUrl + '/payments/vnpay/ipn?vnp_ResponseCode=00', {
        headers: { Accept: 'application/json' },
    });

    contractFailures.add(!check(response, {
        'invalid notification is rejected': (res) => res.status === 200 && res.json('RspCode') === '99',
        'validation contract is preserved': (res) =>
            res.headers['Content-Type']?.includes('application/json') &&
            res.json('Message') === 'Invalid request',
    }));
    sleep(1);
}
