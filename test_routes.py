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

# Admin route check + verify admin is redirected away from /dashboard
r_admin = c.get('/admin/')
assert r_admin.status_code == 200, f'/admin/ returned {r_admin.status_code}'
print(f'GET /admin/: {r_admin.status_code} OK')

r_redir = c.get('/dashboard/')
assert r_redir.status_code == 302 and '/admin' in r_redir.location, f'Admin /dashboard/ should redirect to /admin, got {r_redir.status_code}'
print(f'GET /dashboard/ (as admin -> redirect to /admin/): {r_redir.status_code} OK')

# Switch to regular user via OTP to test user dashboard routes
c.get('/auth/logout')
otp_resp = c.post('/api/auth/send-otp', json={'email': 'test@example.com'}).get_json()
c.post('/api/auth/verify-otp', json={'email': 'test@example.com', 'otp': otp_resp['demo_otp']})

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
]
for path in protected:
    r = c.get(path)
    assert r.status_code == 200, f'{path} returned {r.status_code}: {r.get_data(as_text=True)[:300]}'
    print(f'GET {path}: {r.status_code} OK')

print('ALL ROUTES OK!')
