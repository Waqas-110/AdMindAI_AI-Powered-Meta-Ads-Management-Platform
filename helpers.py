import os
import re
import hmac
import secrets
from datetime import datetime, timezone
from functools import wraps
import requests
from flask import session, redirect, url_for, request, jsonify, current_app
from flask_mail import Mail, Message
from werkzeug.security import generate_password_hash, check_password_hash

from models import db, User, Campaign, ActivityLog

GROQ_API_URL   = 'https://api.groq.com/openai/v1/chat/completions'
GROQ_MODEL     = 'openai/gpt-oss-120b'
GROQ_FALLBACK  = 'openai/gpt-oss-20b'
META_GRAPH_URL = 'https://graph.facebook.com/v21.0'
SAFEPAY_BASE   = 'https://sandbox.api.getsafepay.com'
PASSWORD_MIN_LEN   = 8
MAX_LOGIN_ATTEMPTS = 5
LOGIN_LOCKOUT_TIME = 900
INSTAGRAM_URL      = 'https://www.instagram.com/adpilotaiofficial/'

mail = Mail()

ALLOWED_EXTENSIONS = {'png', 'jpg', 'jpeg', 'gif', 'webp', 'mp4', 'mov', 'webm'}
MAX_FILE_MB = 15


def allowed_file(filename: str) -> bool:
    return '.' in filename and filename.rsplit('.', 1)[1].lower() in ALLOWED_EXTENSIONS


def sanitize(text: str, max_len: int = 500) -> str:
    if not text:
        return ''
    cleaned = re.sub(r'<[^>]+>', '', str(text)).strip()
    return cleaned[:max_len]


def format_money(amount, currency: str = 'PKR') -> str:
    try:
        val = float(amount or 0)
    except (TypeError, ValueError):
        val = 0.0
    return f"{currency} {val:,.0f}"


def format_number(n) -> str:
    try:
        val = float(n or 0)
    except (TypeError, ValueError):
        val = 0.0
    if val >= 1_000_000:
        return f"{round(val / 1_000_000, 1)}M"
    if val >= 1_000:
        return f"{round(val / 1_000, 1)}K"
    return str(int(val)) if val == int(val) else str(val)


def time_ago(dt) -> str:
    if not dt:
        return ''
    if isinstance(dt, str):
        try:
            dt = datetime.fromisoformat(dt)
        except ValueError:
            return dt
    now = datetime.now(timezone.utc).replace(tzinfo=None)
    diff = int((now - dt).total_seconds())
    if diff < 60:
        return 'just now'
    if diff < 3600:
        return f"{diff // 60} min ago"
    if diff < 86400:
        return f"{diff // 3600} hr ago"
    if diff < 604800:
        return f"{diff // 86400} days ago"
    return dt.strftime('%b %d, %Y')


def csrf_token() -> str:
    if 'csrf_token' not in session:
        session['csrf_token'] = secrets.token_hex(32)
    return session['csrf_token']


def verify_csrf_soft() -> bool:
    token = (
        request.form.get('csrf_token')
        or request.headers.get('X-CSRFToken')
        or request.headers.get('X-CSRF-Token')
        or (request.get_json(silent=True) or {}).get('csrf_token')
        or ''
    )
    expected = session.get('csrf_token', '')
    return bool(expected and token and hmac.compare_digest(expected, token))


def is_logged_in() -> bool:
    return bool(session.get('user_id'))


def is_admin() -> bool:
    return is_logged_in() and session.get('user_role') == 'admin'


def get_current_user():
    if not is_logged_in():
        return None
    return db.session.get(User, session['user_id'])


def login_required(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        if not is_logged_in():
            if request.path.startswith('/api/'):
                return jsonify({'error': 'Unauthorized. Please sign in.'}), 401
            return redirect(url_for('login'))
        return f(*args, **kwargs)
    return decorated


def admin_required(f):
    @wraps(f)
    def decorated(*args, **kwargs):
        if not is_logged_in():
            return redirect(url_for('login'))
        if not is_admin():
            return redirect(url_for('dashboard_index'))
        return f(*args, **kwargs)
    return decorated


def log_activity(user_id, action: str, details: str = '', campaign_id=None):
    try:
        entry = ActivityLog(
            user_id=user_id,
            campaign_id=campaign_id,
            action=action,
            details=details,
            ip_address=request.remote_addr or '',
        )
        db.session.add(entry)
        db.session.commit()
    except Exception as exc:
        db.session.rollback()
        current_app.logger.error(f'[AdMindAI Log Error] {exc}')


def send_otp_email(email: str, otp: str, name: str = 'User') -> bool:
    """Send real OTP email. Returns True on success, False on failure."""
    mail_enabled = os.environ.get('MAIL_ENABLED', 'false').lower() == 'true'
    if not mail_enabled:
        current_app.logger.info(f'[DEMO OTP] {email} → {otp}')
        return False  # False = demo mode, caller shows demo_otp

    try:
        msg = Message(
            subject='Your AdMindAI Verification Code',
            recipients=[email],
        )
        msg.html = f"""
        <div style="font-family:Arial,sans-serif;max-width:480px;margin:0 auto;background:#0f0f1a;color:#fff;border-radius:16px;overflow:hidden;">
          <div style="background:linear-gradient(135deg,#6C47FF,#A855F7);padding:32px;text-align:center;">
            <h1 style="margin:0;font-size:28px;font-weight:800;">AdMind<span style="color:#fff;">AI</span></h1>
            <p style="margin:8px 0 0;opacity:.8;font-size:14px;">Let AI Think. You Profit.</p>
          </div>
          <div style="padding:32px;">
            <p style="font-size:16px;">Assalam-o-Alaikum <strong>{name}</strong>! 👋</p>
            <p style="color:rgba(255,255,255,.7);">Aapka verification code yeh hai:</p>
            <div style="background:rgba(108,71,255,.2);border:2px solid rgba(108,71,255,.4);border-radius:12px;padding:24px;text-align:center;margin:24px 0;">
              <span style="font-size:48px;font-weight:900;letter-spacing:16px;color:#A855F7;">{otp}</span>
            </div>
            <p style="color:rgba(255,255,255,.5);font-size:13px;">⏰ Yeh code 10 minutes mein expire ho jayega.</p>
            <p style="color:rgba(255,255,255,.5);font-size:13px;">Agar aapne yeh request nahi ki toh is email ko ignore karein.</p>
          </div>
          <div style="padding:16px 32px;border-top:1px solid rgba(255,255,255,.1);text-align:center;">
            <p style="color:rgba(255,255,255,.3);font-size:12px;margin:0;">© 2025 AdMindAI · Developed by Waqas Anwar</p>
          </div>
        </div>
        """
        mail.send(msg)
        return True
    except Exception as exc:
        current_app.logger.error(f'[AdMindAI Mail Error] {exc}')
        return False


def get_user_stats(user_id: int) -> dict:
    campaigns = Campaign.query.filter_by(user_id=user_id).all()
    stats = {
        'total_campaigns': len(campaigns),
        'active_campaigns': 0,
        'total_spend': 0.0,
        'total_impressions': 0,
        'total_clicks': 0,
        'total_conversions': 0,
        'ctr': 0.0,
        'cpc': 0.0,
    }
    for c in campaigns:
        if c.status == 'active':
            stats['active_campaigns'] += 1
        stats['total_spend'] += float(c.spend or 0)
        stats['total_impressions'] += int(c.impressions or 0)
        stats['total_clicks'] += int(c.clicks or 0)
        stats['total_conversions'] += int(c.conversions or 0)

    if stats['total_impressions'] > 0:
        stats['ctr'] = round((stats['total_clicks'] / stats['total_impressions']) * 100, 2)
    if stats['total_clicks'] > 0:
        stats['cpc'] = round(stats['total_spend'] / stats['total_clicks'], 2)
    return stats


def get_admin_stats() -> dict:
    from models import Business, Payment
    from sqlalchemy import func
    from datetime import timedelta
    now = datetime.now(timezone.utc).replace(tzinfo=None)
    week_ago = now - timedelta(days=7)
    today = now.date()

    total_users     = User.query.count()
    new_this_week   = User.query.filter(User.created_at >= week_ago).count()
    active_today    = User.query.filter(User.last_login >= datetime.combine(today, datetime.min.time())).count()
    total_campaigns = Campaign.query.count()
    live_campaigns  = Campaign.query.filter_by(status='active').count()
    total_revenue   = db.session.query(func.sum(Payment.total_amount)).scalar() or 0.0
    return {
        'total_users': total_users,
        'new_this_week': new_this_week,
        'active_today': active_today,
        'total_campaigns': total_campaigns,
        'live_campaigns': live_campaigns,
        'total_revenue': total_revenue,
    }


def _call_groq_model(model: str, system_prompt: str, user_message: str, temperature: float, max_tokens: int):
    api_key = os.environ.get('GROQ_API_KEY', '')
    if not api_key:
        return None, 'GROQ_API_KEY is not configured in .env'
    try:
        resp = requests.post(
            GROQ_API_URL,
            json={
                'model': model,
                'messages': [
                    {'role': 'system', 'content': system_prompt},
                    {'role': 'user',   'content': user_message},
                ],
                'temperature': temperature,
                'max_tokens': max_tokens,
            },
            headers={
                'Content-Type': 'application/json',
                'Authorization': f'Bearer {api_key}',
            },
            timeout=30,
        )
        data = resp.json()
        if resp.status_code == 200 and data.get('choices'):
            return data['choices'][0]['message']['content'], None
        return None, f"HTTP {resp.status_code}: {data.get('error', {}).get('message', '')}"
    except Exception as exc:
        return None, str(exc)


def call_groq_messages(messages: list, temperature: float = 0.75, max_tokens: int = 1200) -> dict:
    """Call Groq with a full messages array (for multi-turn chat)."""
    api_key = os.environ.get('GROQ_API_KEY', '')
    if not api_key:
        return {'success': False, 'content': 'AI API key not configured.'}
    for model in [GROQ_MODEL, GROQ_FALLBACK]:
        try:
            resp = requests.post(
                GROQ_API_URL,
                json={'model': model, 'messages': messages, 'temperature': temperature, 'max_tokens': max_tokens},
                headers={'Content-Type': 'application/json', 'Authorization': f'Bearer {api_key}'},
                timeout=30,
            )
            data = resp.json()
            if resp.status_code == 200 and data.get('choices'):
                return {'success': True, 'content': data['choices'][0]['message']['content'], 'model': model}
            current_app.logger.warning(f'[Groq {model}] HTTP {resp.status_code}: {data.get("error",{}).get("message","")}')
        except Exception as exc:
            current_app.logger.error(f'[Groq {model} Error] {exc}')
    return {'success': False, 'content': 'AI service temporarily unavailable. Please try again in a moment.'}


def call_groq_ai(system_prompt: str, user_message: str, temperature: float = 0.7, max_tokens: int = 1500) -> dict:
    content, err = _call_groq_model(GROQ_MODEL, system_prompt, user_message, temperature, max_tokens)
    if content is not None:
        return {'success': True, 'content': content}
    current_app.logger.warning(f'[Groq Primary Error] {err} — trying fallback...')
    content, err2 = _call_groq_model(GROQ_FALLBACK, system_prompt, user_message, temperature, max_tokens)
    if content is not None:
        return {'success': True, 'content': content, 'fallback': True}
    current_app.logger.error(f'[Groq Fallback Error] {err2}')
    return {'success': False, 'content': 'AI service temporarily unavailable. Please try again in a moment.'}


def hash_password(password: str) -> str:
    return generate_password_hash(password)


def verify_password(pw_hash: str, password: str) -> bool:
    return check_password_hash(pw_hash, password)


def create_safepay_checkout(amount: float, currency: str = 'PKR', order_id: str = '', redirect_url: str = '', cancel_url: str = '') -> dict:
    """Initialize a real Safepay Sandbox v3 order + passport auth token (tbt) and return checkout URL."""
    from urllib.parse import urlencode
    api_key = os.environ.get('SAFEPAY_API_KEY', '').strip()
    secret_key = os.environ.get('SAFEPAY_SECRET_KEY', '').strip()
    env = os.environ.get('SAFEPAY_ENV', 'sandbox').strip()
    base = 'https://sandbox.api.getsafepay.com' if env == 'sandbox' else 'https://api.getsafepay.com'
    if not api_key:
        return {'success': False, 'error': 'SAFEPAY_API_KEY is not configured.'}
    try:
        tbt = ''
        token = ''
        if secret_key:
            # 1) Fetch auth passport token (tbt) required by /checkout/pay
            r_tbt = requests.post(
                f'{base}/client/passport/v1/token',
                headers={'X-SFPY-MERCHANT-SECRET': secret_key},
                timeout=15,
            )
            if r_tbt.status_code in (200, 201):
                tbt = (r_tbt.json() or {}).get('data') or ''

            # 2) Create v3 payment tracker (amount in minor units / paisa)
            r_v3 = requests.post(
                f'{base}/order/payments/v3/',
                json={
                    'merchant_api_key': api_key,
                    'intent': 'CYBERSOURCE',
                    'mode': 'payment',
                    'currency': currency,
                    'amount': int(round(float(amount) * 100)),
                },
                headers={'X-SFPY-MERCHANT-SECRET': secret_key, 'Content-Type': 'application/json'},
                timeout=15,
            )
            if r_v3.status_code in (200, 201):
                token = (((r_v3.json() or {}).get('data') or {}).get('tracker') or {}).get('token') or ''

        # Fallback to v1 init if v3 wasn't used
        if not token:
            resp = requests.post(
                f'{base}/order/v1/init',
                json={
                    'client': api_key,
                    'amount': int(round(float(amount))),
                    'currency': currency,
                    'environment': env,
                },
                headers={'Content-Type': 'application/json'},
                timeout=15,
            )
            data = resp.json()
            token = (data.get('data') or {}).get('token') or ''
            if resp.status_code != 200 or not token:
                return {'success': False, 'error': data.get('status', {}).get('message', f'HTTP {resp.status_code}')}

        q = {'beacon': token, 'tracker': token, 'env': env, 'source': 'hosted'}
        if tbt:
            q['tbt'] = tbt
        if order_id:
            q['order_id'] = order_id
        if redirect_url:
            q['redirect_url'] = redirect_url
        if cancel_url:
            q['cancel_url'] = cancel_url
        checkout_url = f'{base}/checkout/pay?{urlencode(q)}'
        return {'success': True, 'tracker': token, 'checkout_url': checkout_url}
    except Exception as exc:
        return {'success': False, 'error': str(exc)}


def verify_safepay_tracker(tracker: str) -> dict:
    """Verify a Safepay payment tracker against the Safepay API."""
    api_key = os.environ.get('SAFEPAY_API_KEY', '').strip()
    env = os.environ.get('SAFEPAY_ENV', 'sandbox').strip()
    base = 'https://sandbox.api.getsafepay.com' if env == 'sandbox' else 'https://api.getsafepay.com'
    if not api_key or not tracker:
        return {'success': False, 'paid': False, 'error': 'Missing API key or tracker.'}
    try:
        resp = requests.get(
            f'{base}/reporter/api/v1/payments/{tracker}',
            headers={'X-SFPY-MERCHANT-SECRET': os.environ.get('SAFEPAY_SECRET_KEY', '')},
            timeout=15,
        )
        data = resp.json() if resp.headers.get('content-type', '').startswith('application/json') else {}
        state = ((data.get('data') or {}).get('state') or '').upper()
        return {'success': resp.status_code == 200, 'paid': state == 'PAID', 'state': state or 'PENDING', 'raw': data}
    except Exception as exc:
        return {'success': False, 'paid': False, 'error': str(exc)}


def check_meta_connection() -> dict:
    """Verify the configured Meta Graph API v21.0 access token and ad account."""
    token = os.environ.get('META_ACCESS_TOKEN', '').strip()
    acct = os.environ.get('META_AD_ACCOUNT_ID', '').strip()
    if not token or not acct:
        return {'connected': False, 'error': 'META_ACCESS_TOKEN or META_AD_ACCOUNT_ID not configured.'}
    try:
        resp = requests.get(
            f'{META_GRAPH_URL}/{acct}',
            params={'fields': 'id,name,account_status,currency', 'access_token': token},
            timeout=15,
        )
        data = resp.json()
        if resp.status_code == 200 and data.get('id'):
            return {'connected': True, 'account': data}
        err_msg = (data.get('error') or {}).get('message', f'HTTP {resp.status_code}')
        return {'connected': False, 'error': err_msg}
    except Exception as exc:
        return {'connected': False, 'error': str(exc)}
