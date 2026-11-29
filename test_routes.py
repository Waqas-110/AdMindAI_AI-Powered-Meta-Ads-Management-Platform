import re, sys
sys.path.insert(0, '.')
from api.index import app

c = app.test_client()

# Public routes
for path in ['/', '/auth/login', '/auth/register', '/auth/forgot-password']:
    r = c.get(path)
    assert r.status_code == 200, f'{path}: {r.status_code}'
    print(f'GET {path}: {r.status_code} OK')

# send-otp
r3 = c.post('/api/auth/send-otp', json={'email': 'test@example.com'})
assert r3.status_code == 200, f'send-otp: {r3.status_code}'
print(f'POST /api/auth/send-otp: {r3.status_code} OK | {r3.get_data(as_text=True)[:120]}')

# Login as admin
r_login = c.get('/auth/login')
csrf = re.search(rb'name="csrf_token" value="([^"]+)"', r_login.data).group(1).decode()
r4 = c.post('/auth/login', data={'csrf_token': csrf, 'email': 'admin@gmail.com', 'password': '123456'})
assert r4.status_code in (200, 302), f'Admin login: {r4.status_code}'
print(f'POST /auth/login (admin): {r4.status_code} OK')

# Protected routes
protected = [
    '/onboarding',
    '/dashboard/',
    '/dashboard/chat',
    '/dashboard/business',
    '/dashboard/strategy',
    '/dashboard/keywords',
    '/dashboard/adcopy',
    '/dashboard/campaigns',
    '/dashboard/optimization',
    '/dashboard/integrations',
    '/dashboard/payments',
    '/dashboard/settings',
    '/admin/',
]
for path in protected:
    r = c.get(path)
    assert r.status_code == 200, f'{path} returned {r.status_code}: {r.get_data(as_text=True)[:300]}'
    print(f'GET {path}: {r.status_code} OK')

print('ALL ROUTES OK!')
