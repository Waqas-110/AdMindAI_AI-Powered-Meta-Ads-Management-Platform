import os
import re
import json
import time
import math
import random
import secrets
from urllib.parse import urlencode
from datetime import datetime, timezone
from itsdangerous import URLSafeTimedSerializer, BadSignature, SignatureExpired

from dotenv import load_dotenv
from flask import (
    Flask, render_template, request, redirect, url_for,
    session, flash, jsonify, current_app
)
from sqlalchemy import inspect, text

from models import (
    db, utcnow, User, Business, Campaign, AdSet,
    Advertisement, Keyword, AiRecommendation, ActivityLog, AiStrategy, Payment, ApiConnection, MediaAsset
)
from helpers import (
    sanitize, format_money, format_number, time_ago,
    csrf_token, verify_csrf_soft, is_logged_in, is_admin,
    get_current_user, login_required, admin_required,
    log_activity, get_user_stats, get_admin_stats, call_groq_ai, call_groq_messages,
    hash_password, verify_password, send_otp_email,
    allowed_file, mail,
    create_safepay_checkout, verify_safepay_tracker, check_meta_connection,
    GROQ_MODEL, GROQ_FALLBACK, PASSWORD_MIN_LEN,
    MAX_LOGIN_ATTEMPTS, LOGIN_LOCKOUT_TIME, INSTAGRAM_URL
)

load_dotenv()

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

app = Flask(
    __name__,
    template_folder=os.path.join(BASE_DIR, 'templates'),
    static_folder=os.path.join(BASE_DIR, 'assets'),
    static_url_path='/assets',
)

# ─── Configuration ────────────────────────────────────────────────────────────
app.secret_key = os.environ.get('SECRET_KEY', 'admindai-local-dev-secret-change-in-production')
app.config['SESSION_COOKIE_HTTPONLY'] = True
app.config['SESSION_COOKIE_SAMESITE'] = 'Lax'
app.config['SESSION_COOKIE_SECURE'] = bool(os.environ.get('VERCEL'))

# Flask-Mail config
app.config['MAIL_SERVER']   = os.environ.get('MAIL_SERVER', 'smtp.gmail.com')
app.config['MAIL_PORT']     = int(os.environ.get('MAIL_PORT', 587))
app.config['MAIL_USE_TLS']  = os.environ.get('MAIL_USE_TLS', 'true').lower() == 'true'
app.config['MAIL_USERNAME'] = os.environ.get('MAIL_USERNAME', '')
app.config['MAIL_PASSWORD'] = os.environ.get('MAIL_PASSWORD', '')
app.config['MAIL_DEFAULT_SENDER'] = os.environ.get('MAIL_DEFAULT_SENDER', 'AdMindAI <noreply@admindai.com>')

IS_VERCEL = bool(os.environ.get('VERCEL'))

db_url = os.environ.get('DATABASE_URL', '').strip()
if db_url.startswith('postgres://'):
    db_url = db_url.replace('postgres://', 'postgresql+pg8000://', 1)
elif db_url.startswith('postgresql://'):
    db_url = db_url.replace('postgresql://', 'postgresql+pg8000://', 1)
if not db_url:
    db_dir = '/tmp' if IS_VERCEL else BASE_DIR
    db_url = 'sqlite:///' + os.path.join(db_dir, 'admindai.db')

app.config['SQLALCHEMY_DATABASE_URI'] = db_url
app.config['SQLALCHEMY_TRACK_MODIFICATIONS'] = False

db.init_app(app)
mail.init_app(app)

# Upload folder (/tmp on Vercel since deployment filesystem is read-only)
UPLOAD_FOLDER = '/tmp/admindai_uploads' if IS_VERCEL else os.path.join(BASE_DIR, 'assets', 'uploads')
os.makedirs(UPLOAD_FOLDER, exist_ok=True)
app.config['UPLOAD_FOLDER'] = UPLOAD_FOLDER
app.config['MAX_CONTENT_LENGTH'] = 15 * 1024 * 1024  # 15MB

META_AD_ACCOUNT_ID = os.environ.get('META_AD_ACCOUNT_ID', 'act_323124128710589')
META_API_MODE = os.environ.get('META_API_MODE', 'demo')


def ensure_columns():
    """Safely add new columns to existing tables without dropping data."""
    inspector = inspect(db.engine)
    migrations = {
        'users': [
            ('otp_code', 'VARCHAR(10)'),
            ('otp_expires', 'DATETIME'),
            ('preferred_language', 'VARCHAR(10)'),
        ],
        'campaigns': [
            ('media_url', 'TEXT'),
            ('platform_fee', 'FLOAT DEFAULT 0'),
            ('payment_status', "VARCHAR(20) DEFAULT 'unpaid'"),
            ('daily_budget', 'FLOAT DEFAULT 0'),
            ('reach', 'INTEGER DEFAULT 0'),
            ('link_clicks', 'INTEGER DEFAULT 0'),
            ('leads', 'INTEGER DEFAULT 0'),
            ('cpc', 'FLOAT DEFAULT 0'),
            ('cpm', 'FLOAT DEFAULT 0'),
            ('duration_days', 'INTEGER DEFAULT 7'),
            ('target_age_min', 'INTEGER DEFAULT 18'),
            ('target_age_max', 'INTEGER DEFAULT 65'),
            ('target_locations', 'TEXT'),
            ('audience_interests', 'TEXT'),
            ('ai_strategy', 'TEXT'),
            ('meta_campaign_id', 'VARCHAR(100)'),
            ('last_synced', 'DATETIME'),
        ],
        'businesses': [
            ('logo_path', 'VARCHAR(500)'),
            ('brand_icon_path', 'VARCHAR(500)'),
            ('business_category', 'VARCHAR(150)'),
            ('business_description', 'TEXT'),
            ('target_country', 'VARCHAR(100)'),
            ('target_city', 'VARCHAR(100)'),
            ('business_email', 'VARCHAR(200)'),
            ('contact_number', 'VARCHAR(50)'),
            ('target_customer_type', 'VARCHAR(100)'),
        ],
        'advertisements': [
            ('name', 'VARCHAR(255)'),
            ('status', "VARCHAR(20) DEFAULT 'draft'"),
            ('impressions', 'INTEGER DEFAULT 0'),
            ('reach', 'INTEGER DEFAULT 0'),
            ('clicks', 'INTEGER DEFAULT 0'),
            ('link_clicks', 'INTEGER DEFAULT 0'),
            ('ctr', 'FLOAT DEFAULT 0'),
            ('cpc', 'FLOAT DEFAULT 0'),
            ('cpm', 'FLOAT DEFAULT 0'),
            ('leads', 'INTEGER DEFAULT 0'),
            ('conversions', 'INTEGER DEFAULT 0'),
            ('spend', 'FLOAT DEFAULT 0'),
            ('meta_ad_id', 'VARCHAR(100)'),
            ('last_synced', 'DATETIME'),
        ],
        'ai_recommendations': [
            ('title', 'VARCHAR(255)'),
            ('description', 'TEXT'),
            ('severity', "VARCHAR(20) DEFAULT 'information'"),
            ('ad_id', 'INTEGER'),
        ],
        'media_assets': [
            ('ad_id', 'INTEGER'),
            ('ai_headline', 'VARCHAR(255)'),
            ('ai_primary_text', 'TEXT'),
            ('ai_description', 'TEXT'),
            ('ai_cta', 'VARCHAR(100)'),
            ('ai_placement', 'VARCHAR(100)'),
            ('ai_quality_feedback', 'TEXT'),
        ],
    }
    for table, cols in migrations.items():
        if table in inspector.get_table_names():
            existing = {c['name'] for c in inspector.get_columns(table)}
            for col_name, col_type in cols:
                if col_name not in existing:
                    try:
                        db.session.execute(text(f'ALTER TABLE {table} ADD COLUMN {col_name} {col_type}'))
                    except Exception:
                        db.session.rollback()
    db.session.commit()


def init_db():
    """Create tables and ensure default admin user exists."""
    db.create_all()
    ensure_columns()
    admin_email = 'admin@gmail.com'
    # Use raw SQL to check for admin since model may have new columns not yet in DB
    result = db.session.execute(text("SELECT id FROM users WHERE email = :e"), {'e': admin_email}).fetchone()
    if not result:
        admin = User(
            full_name='Admin',
            email=admin_email,
            password_hash=hash_password('123456'),
            role='admin',
            is_active=True,
        )
        db.session.add(admin)
        db.session.commit()


with app.app_context():
    init_db()


@app.after_request
def add_security_headers(response):
    response.headers['X-Content-Type-Options'] = 'nosniff'
    response.headers['X-Frame-Options'] = 'SAMEORIGIN'
    response.headers['X-XSS-Protection'] = '1; mode=block'
    response.headers['Referrer-Policy'] = 'strict-origin-when-cross-origin'
    return response


@app.context_processor
def inject_globals():
    return {
        'APP_NAME': 'AdMindAI',
        'APP_TAGLINE': 'Let AI Think. You Profit.',
        'INSTAGRAM_URL': INSTAGRAM_URL,
        'GROQ_MODEL': GROQ_MODEL,
        'GROQ_FALLBACK': GROQ_FALLBACK,
        'META_AD_ACCOUNT_ID': META_AD_ACCOUNT_ID,
        'META_API_MODE': META_API_MODE,
        'current_user': get_current_user(),
        'csrf_token': csrf_token,
        'format_money': format_money,
        'format_number': format_number,
        'time_ago': time_ago,
        'current_year': datetime.now().year,
    }


# ─── Landing Page ─────────────────────────────────────────────────────────────
@app.before_request
def restrict_admin_to_admin_panel():
    """Ensure admin accounts only access Admin Dashboard (never regular user dashboard)."""
    if is_logged_in() and is_admin():
        if request.path.startswith('/dashboard') or request.path.startswith('/onboarding'):
            return redirect(url_for('admin_index'))


@app.before_request
def enforce_business_profile_first():
    """Redirect users to Business Profile creation if they don't have one yet."""
    if not is_logged_in() or is_admin():
        return
    allowed = (
        '/dashboard/business', '/assets/', '/auth/', '/api/auth/',
        '/favicon', '/logout',
    )
    if any(request.path.startswith(p) for p in allowed):
        return
    if request.path.startswith('/dashboard') or request.path.startswith('/onboarding'):
        uid = session.get('user_id')
        if uid:
            has_biz = db.session.execute(
                text("SELECT id FROM businesses WHERE user_id = :u LIMIT 1"), {'u': uid}
            ).fetchone()
            if not has_biz:
                flash('Please create your Business Profile first before using the platform.', 'info')
                return redirect(url_for('dashboard_business'))


@app.route('/')
def index():
    if is_logged_in():
        return redirect(url_for('admin_index') if is_admin() else url_for('dashboard_index'))
    return render_template('index.html')


@app.route('/favicon.ico')
def favicon():
    return redirect(url_for('static', filename='img/favicon.svg'))


# ─── Authentication ───────────────────────────────────────────────────────────
@app.route('/auth/login', methods=['GET', 'POST'])
def login():
    if is_logged_in():
        return redirect(url_for('admin_index') if is_admin() else url_for('dashboard_index'))

    error = ''
    email_val = ''
    if request.method == 'POST':
        if not verify_csrf_soft():
            error = 'Security token mismatch. Please refresh the page.'
        else:
            email_val = sanitize(request.form.get('email', ''), 191).lower()
            password = request.form.get('password', '')
            if not email_val or not password:
                error = 'Please enter your email and password.'
            else:
                attempts_map = session.get('login_attempts', {})
                lockout_map = session.get('login_lockout', {})
                attempts = attempts_map.get(email_val, 0)
                lock_time = lockout_map.get(email_val, 0)

                if attempts >= MAX_LOGIN_ATTEMPTS and time.time() < lock_time:
                    wait = math.ceil((lock_time - time.time()) / 60)
                    error = f"Too many attempts. Try again in {wait} minutes."
                else:
                    user = User.query.filter_by(email=email_val, is_active=True).first()
                    if not user or not verify_password(user.password_hash, password):
                        attempts_map[email_val] = attempts + 1
                        if attempts_map[email_val] >= MAX_LOGIN_ATTEMPTS:
                            lockout_map[email_val] = time.time() + LOGIN_LOCKOUT_TIME
                        session['login_attempts'] = attempts_map
                        session['login_lockout'] = lockout_map
                        error = 'Invalid email or password.'
                    else:
                        attempts_map.pop(email_val, None)
                        lockout_map.pop(email_val, None)
                        session['login_attempts'] = attempts_map
                        session['login_lockout'] = lockout_map
                        session['user_id'] = user.id
                        session['user_name'] = user.full_name
                        session['user_email'] = user.email
                        session['user_role'] = user.role
                        user.last_login = utcnow()
                        db.session.commit()
                        return redirect(url_for('admin_index') if user.role == 'admin' else url_for('dashboard_index'))

    return render_template('auth/login.html', error=error, email_val=email_val)


@app.route('/auth/register', methods=['GET', 'POST'])
def register():
    if is_logged_in():
        return redirect(url_for('dashboard_index'))

    error = ''
    success = ''
    name_val = ''
    email_val = ''
    demo_otp = ''
    step = 'form'

    pending = session.get('pending_register')
    if pending and request.method == 'GET' and request.args.get('step') == 'verify':
        step = 'verify'
        email_val = pending.get('email', '')

    if request.method == 'POST':
        if not verify_csrf_soft():
            error = 'Security token mismatch. Please refresh the page.'
        elif request.form.get('step') == 'verify_otp':
            step = 'verify'
            otp_input = sanitize(request.form.get('otp', ''), 10).strip()
            pending = session.get('pending_register')
            if not pending:
                error = 'Registration session expired. Please register again.'
                step = 'form'
            elif time.time() > pending.get('otp_expires', 0):
                error = 'OTP has expired. Please resend a new OTP.'
            elif otp_input != pending.get('otp_code'):
                error = 'Invalid OTP code. Please check your email and try again.'
            elif User.query.filter_by(email=pending['email']).first():
                session.pop('pending_register', None)
                error = 'This email is already registered. Please sign in.'
                step = 'form'
            else:
                user = User(
                    full_name=pending['full_name'],
                    email=pending['email'],
                    password_hash=pending['password_hash'],
                    role='user',
                    is_active=True,
                )
                db.session.add(user)
                db.session.commit()
                log_activity(user.id, 'register', 'New user registered & email OTP verified')
                session.pop('pending_register', None)

                session['user_id'] = user.id
                session['user_name'] = user.full_name
                session['user_email'] = user.email
                session['user_role'] = user.role
                flash('Email verified! Welcome to AdMindAI.', 'success')
                return redirect(url_for('onboarding'))
            if pending:
                email_val = pending.get('email', '')
        else:
            name_val = sanitize(request.form.get('full_name', ''), 100)
            email_val = sanitize(request.form.get('email', ''), 191).lower()
            password = request.form.get('password', '')
            confirm = request.form.get('confirm_password', '')
            terms = request.form.get('terms', '')

            if not name_val or not email_val or not password or not confirm:
                error = 'All fields are required.'
            elif not re.match(r'^[^@\s]+@[^@\s]+\.[^@\s]+$', email_val):
                error = 'Please enter a valid email address.'
            elif len(password) < PASSWORD_MIN_LEN:
                error = f'Password must be at least {PASSWORD_MIN_LEN} characters.'
            elif password != confirm:
                error = 'Passwords do not match.'
            elif not terms:
                error = 'You must accept the terms and conditions.'
            elif User.query.filter_by(email=email_val).first():
                error = 'This email is already registered.'
            else:
                otp = f"{secrets.randbelow(900000) + 100000}"
                session['pending_register'] = {
                    'full_name': name_val,
                    'email': email_val,
                    'password_hash': hash_password(password),
                    'otp_code': otp,
                    'otp_expires': time.time() + 600,
                    'otp_last_sent': time.time(),
                }
                real_sent = send_otp_email(email_val, otp, name_val)
                step = 'verify'
                if real_sent:
                    success = f'Verification OTP sent to {email_val}. Please check your inbox.'
                else:
                    demo_otp = otp
                    success = f'OTP generated for {email_val}.'

    cooldown_remaining = 0
    if step == 'verify' and session.get('pending_register'):
        elapsed = time.time() - session['pending_register'].get('otp_last_sent', 0)
        cooldown_remaining = max(0, int(60 - elapsed))

    return render_template(
        'auth/register.html',
        error=error,
        success=success,
        name_val=name_val,
        email_val=email_val,
        step=step,
        demo_otp=demo_otp,
        cooldown_remaining=cooldown_remaining,
    )


@app.route('/auth/register/resend-otp', methods=['POST'])
def register_resend_otp():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403
    pending = session.get('pending_register')
    if not pending:
        return jsonify({'error': 'Registration session expired. Please submit the form again.'}), 400
    elapsed = time.time() - pending.get('otp_last_sent', 0)
    if elapsed < 60:
        return jsonify({'error': f'Please wait {int(60 - elapsed)}s before resending.'}), 429
    otp = f"{secrets.randbelow(900000) + 100000}"
    pending['otp_code'] = otp
    pending['otp_expires'] = time.time() + 600
    pending['otp_last_sent'] = time.time()
    session['pending_register'] = pending
    real_sent = send_otp_email(pending['email'], otp, pending['full_name'])
    resp = {'success': True, 'message': f"New OTP sent to {pending['email']}"}
    if not real_sent:
        resp['demo_otp'] = otp
    return jsonify(resp)


@app.route('/auth/logout')
def logout():
    uid = session.get('user_id', 0)
    if uid:
        log_activity(uid, 'logout', 'User logged out')
    session.clear()
    return redirect(url_for('login'))


@app.route('/auth/forgot-password', methods=['GET', 'POST'])
def forgot_password():
    if is_logged_in():
        return redirect(url_for('dashboard_index'))

    error = ''
    success = ''
    reset_token = ''
    step = request.args.get('step', '1')

    if request.method == 'POST':
        if not verify_csrf_soft():
            error = 'Security token mismatch.'
        elif step == '1':
            email = sanitize(request.form.get('email', ''), 191).lower()
            if not email or not re.match(r'^[^@\s]+@[^@\s]+\.[^@\s]+$', email):
                error = 'Please enter a valid email address.'
            else:
                user = User.query.filter_by(email=email, is_active=True).first()
                if user:
                    token = secrets.token_hex(32)
                    user.reset_token = hash_password(token)
                    user.reset_expires = datetime.fromtimestamp(time.time() + 3600, tz=timezone.utc).replace(tzinfo=None)
                    db.session.commit()
                    reset_token = token
                    session['reset_email_pending'] = email
                success = 'Reset instructions sent! In demo mode, your token is shown below.'
        elif step == '2':
            email = session.get('reset_email_pending') or sanitize(request.form.get('email', ''), 191).lower()
            token = sanitize(request.form.get('token', ''), 100)
            new_pass = request.form.get('new_password', '')
            confirm = request.form.get('confirm_password', '')

            if new_pass != confirm:
                error = 'Passwords do not match.'
            elif len(new_pass) < PASSWORD_MIN_LEN:
                error = f'Password must be at least {PASSWORD_MIN_LEN} characters.'
            else:
                user = User.query.filter_by(email=email).first()
                now = utcnow()
                if not user or not user.reset_token or not user.reset_expires or user.reset_expires <= now or not verify_password(user.reset_token, token):
                    error = 'Invalid or expired reset token.'
                else:
                    user.password_hash = hash_password(new_pass)
                    user.reset_token = None
                    user.reset_expires = None
                    db.session.commit()
                    session.pop('reset_email_pending', None)
                    flash('Password reset successfully! Please sign in with your new password.', 'success')
                    return redirect(url_for('login'))

    return render_template(
        'auth/forgot_password.html',
        error=error,
        success=success,
        reset_token=reset_token,
        step=step,
        has_pending_email=bool(session.get('reset_email_pending')),
    )


# ─── Admin Panel ──────────────────────────────────────────────────────────────
@app.route('/admin/', methods=['GET', 'POST'])
@admin_required
def admin_index():
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('admin_index'))
        uid = int(request.form.get('user_id') or 0)
        act = request.form.get('action', '')
        if uid and uid != session['user_id']:
            u = db.session.get(User, uid)
            if u:
                if act == 'toggle_active':
                    u.is_active = not u.is_active
                    db.session.commit()
                    flash(f'User {"activated" if u.is_active else "suspended"} successfully.', 'success')
                elif act == 'delete_user':
                    uname = u.full_name
                    # Remove related data first
                    ActivityLog.query.filter_by(user_id=uid).delete()
                    db.session.delete(u)
                    db.session.commit()
                    flash(f'User "{uname}" deleted permanently.', 'success')
                elif act == 'set_password':
                    new_pw = request.form.get('new_password', '').strip()
                    if len(new_pw) < 6:
                        flash('Password must be at least 6 characters.', 'danger')
                    else:
                        u.password_hash = hash_password(new_pw)
                        db.session.commit()
                        log_activity(session['user_id'], 'admin_set_password', f'Admin set password for {u.email}')
                        flash(f'Password updated for {u.email}.', 'success')
        return redirect(url_for('admin_index'))

    astats = get_admin_stats()
    users = User.query.order_by(User.id.desc()).limit(30).all()
    raw_logs = (
        db.session.query(ActivityLog, User.email)
        .outerjoin(User, ActivityLog.user_id == User.id)
        .order_by(ActivityLog.id.desc())
        .limit(20)
        .all()
    )
    logs = [{'action': l.action, 'details': l.details, 'created_at': l.created_at, 'email': email or 'system'} for l, email in raw_logs]
    live_campaigns = Campaign.query.filter_by(status='active').order_by(Campaign.id.desc()).limit(10).all()

    return render_template(
        'admin/index.html',
        page_title='Admin Panel',
        active_nav='admin',
        astats=astats,
        users=users,
        logs=logs,
        live_campaigns=live_campaigns,
    )


# ─── Dashboard Routes ─────────────────────────────────────────────────────────
@app.route('/dashboard/')
@login_required
def dashboard_index():
    uid = session['user_id']
    stats = get_user_stats(uid)
    raw_campaigns = (
        db.session.query(Campaign, Business.business_name)
        .outerjoin(Business, Campaign.business_id == Business.id)
        .filter(Campaign.user_id == uid)
        .order_by(Campaign.id.desc())
        .all()
    )

    # Preload latest AI recommendation per campaign
    recs_by_camp = {}
    for rec in AiRecommendation.query.filter_by(user_id=uid).order_by(AiRecommendation.id.desc()).all():
        if rec.campaign_id and rec.campaign_id not in recs_by_camp:
            recs_by_camp[rec.campaign_id] = rec

    # Preload advertisement headline/media per campaign
    ads_by_camp = {}
    for ad in Advertisement.query.filter_by(user_id=uid).order_by(Advertisement.id.desc()).all():
        if ad.campaign_id and ad.campaign_id not in ads_by_camp:
            ads_by_camp[ad.campaign_id] = ad

    campaigns = []
    for c, bname in raw_campaigns:
        impr = int(c.impressions or 0)
        clicks = int(c.clicks or 0)
        spend = float(c.spend or 0)
        budget = float(c.budget or 0)
        ctr = round((clicks / impr) * 100, 2) if impr else 0.0
        ad_obj = ads_by_camp.get(c.id)
        media_url = c.media_url or (ad_obj.media_url if ad_obj else None)
        is_video = bool(media_url and media_url.lower().endswith(('.mp4', '.mov', '.webm')))

        # Compute Warning
        if c.status == 'draft':
            warning = 'Draft Ad: Launch this ad to start getting views & clicks.'
            warning_level = 'warning'
        elif c.status == 'paused':
            warning = 'Paused: Ad delivery is stopped — no new views or clicks.'
            warning_level = 'warning'
        elif impr == 0:
            warning = '0 Views: Check targeting, budget, or activate campaign.'
            warning_level = 'danger'
        elif budget > 0 and spend >= budget * 0.9:
            warning = 'Budget Alert: 90%+ of budget spent — may stop soon.'
            warning_level = 'warning'
        elif impr > 100 and ctr < 1.0:
            warning = f'Low CTR ({ctr}%): People see the ad but rarely click.'
            warning_level = 'danger'
        elif not media_url:
            warning = 'No Media: Upload a photo or video to boost views.'
            warning_level = 'warning'
        else:
            warning = 'Healthy: Views and clicks are performing normally.'
            warning_level = 'ok'

        # Compute AI Suggestion
        rec = recs_by_camp.get(c.id)
        if rec:
            ai_suggestion = f"{rec.title}: {rec.description}"
        elif not media_url:
            ai_suggestion = 'Upload a short vertical video (Reels) or high-contrast product photo to increase views by 2x.'
        elif c.status in ('draft', 'paused'):
            ai_suggestion = 'Activate this ad with a clear CTA ("Shop Now" / "Message Us") and test 2 creatives for more views.'
        elif ctr < 1.5:
            ai_suggestion = 'Improve the first 3 seconds of your video/headline with a clear offer or discount to lift clicks.'
        else:
            ai_suggestion = 'Good engagement! Keep this creative running and duplicate to a broader lookalike audience for more views.'

        campaigns.append({
            'id': c.id,
            'name': c.name,
            'headline': ad_obj.headline if ad_obj else '',
            'platform': c.platform,
            'status': c.status,
            'budget': budget,
            'spend': spend,
            'impressions': impr,
            'clicks': clicks,
            'conversions': int(c.conversions or 0),
            'ctr': ctr,
            'is_demo': c.is_demo,
            'business_name': bname,
            'media_url': media_url,
            'is_video': is_video,
            'warning': warning,
            'warning_level': warning_level,
            'ai_suggestion': ai_suggestion,
        })

    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    pending_recs = AiRecommendation.query.filter_by(user_id=uid, status='pending').count()

    return render_template(
        'dashboard/index.html',
        page_title='Dashboard Overview',
        active_nav='dashboard',
        stats=stats,
        campaigns=campaigns,
        business=business,
        pending_recs=pending_recs,
    )


@app.route('/dashboard/business', methods=['GET', 'POST'])
@login_required
def dashboard_business():
    uid = session['user_id']
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_business'))

        action = request.form.get('action', 'save')
        if action == 'delete' and request.form.get('id'):
            del_id = int(request.form['id'])
            biz = Business.query.filter_by(id=del_id, user_id=uid).first()
            if biz:
                db.session.delete(biz)
                db.session.commit()
                log_activity(uid, 'business_deleted', f'Deleted business ID {del_id}')
                flash('Business profile deleted.', 'success')
            return redirect(url_for('dashboard_business'))

        name = sanitize(request.form.get('business_name', ''), 200)
        category = sanitize(request.form.get('business_category', ''), 150)
        industry = sanitize(request.form.get('industry', ''), 100)
        description = sanitize(request.form.get('business_description', ''), 2000)
        location = sanitize(request.form.get('location', ''), 200)
        website = sanitize(request.form.get('website_url', ''), 500)
        products = sanitize(request.form.get('products_services', ''), 1500)
        audience = sanitize(request.form.get('target_audience', ''), 1000)
        target_country = sanitize(request.form.get('target_country', ''), 100)
        target_city = sanitize(request.form.get('target_city', ''), 100)
        biz_email = sanitize(request.form.get('business_email', ''), 200)
        contact = sanitize(request.form.get('contact_number', ''), 50)
        customer_type = sanitize(request.form.get('target_customer_type', ''), 100)
        goals = sanitize(request.form.get('marketing_goals', ''), 1000)
        budget = max(0.0, float(request.form.get('monthly_budget') or 0))
        currency = sanitize(request.form.get('currency', 'PKR'), 10)
        edit_id = int(request.form['id']) if request.form.get('id') else None

        if not name:
            flash('Business Name is required.', 'danger')
            return redirect(url_for('dashboard_business'))
        if website:
            if not re.match(r'^https?://', website, re.IGNORECASE):
                website = 'https://' + website
            if not re.match(r'^https?://[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}', website):
                flash('Please enter a valid Website URL.', 'danger')
                return redirect(url_for('dashboard_business'))

        # Handle logo upload
        logo_name = ''
        logo_file = request.files.get('logo')
        if logo_file and logo_file.filename and allowed_file(logo_file.filename):
            ext = logo_file.filename.rsplit('.', 1)[1].lower()
            logo_name = f"logo_{uid}_{secrets.token_hex(4)}.{ext}"
            logo_file.save(os.path.join(app.config['UPLOAD_FOLDER'], logo_name))

        # Handle brand icon upload
        icon_name = ''
        icon_file = request.files.get('brand_icon')
        if icon_file and icon_file.filename and allowed_file(icon_file.filename):
            ext = icon_file.filename.rsplit('.', 1)[1].lower()
            icon_name = f"icon_{uid}_{secrets.token_hex(4)}.{ext}"
            icon_file.save(os.path.join(app.config['UPLOAD_FOLDER'], icon_name))

        if edit_id:
            biz = Business.query.filter_by(id=edit_id, user_id=uid).first()
            if biz:
                biz.business_name = name
                biz.business_category = category
                biz.industry = industry
                biz.business_description = description
                biz.location = location
                biz.website_url = website
                biz.products_services = products
                biz.target_audience = audience
                biz.target_country = target_country
                biz.target_city = target_city
                biz.business_email = biz_email
                biz.contact_number = contact
                biz.target_customer_type = customer_type
                biz.marketing_goals = goals
                biz.monthly_budget = budget
                biz.currency = currency
                if logo_name:
                    biz.logo_path = logo_name
                if icon_name:
                    biz.brand_icon_path = icon_name
                db.session.commit()
                log_activity(uid, 'business_updated', f'Updated business: {name}')
                flash('Business profile updated!', 'success')
        else:
            biz = Business(
                user_id=uid, business_name=name, business_category=category,
                industry=industry, business_description=description,
                location=location, website_url=website, products_services=products,
                target_audience=audience, target_country=target_country,
                target_city=target_city, business_email=biz_email,
                contact_number=contact, target_customer_type=customer_type,
                marketing_goals=goals, monthly_budget=budget, currency=currency,
            )
            if logo_name:
                biz.logo_path = logo_name
            if icon_name:
                biz.brand_icon_path = icon_name
            db.session.add(biz)
            db.session.commit()
            log_activity(uid, 'business_created', f'Created business: {name}')
            flash('Business profile saved! Now go to AI Campaign Assistant.', 'success')
            return redirect(url_for('dashboard_chat'))
        return redirect(url_for('dashboard_business'))

    businesses = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).all()
    editing = None
    if request.args.get('edit'):
        editing = Business.query.filter_by(id=int(request.args['edit']), user_id=uid).first()

    is_first_time = len(businesses) == 0

    return render_template(
        'dashboard/business.html',
        page_title='Business Profile',
        active_nav='business',
        businesses=businesses,
        editing=editing,
        is_first_time=is_first_time,
    )


@app.route('/dashboard/strategy')
@login_required
def dashboard_strategy():
    uid = session['user_id']
    businesses = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).all()
    raw_strategies = (
        db.session.query(AiStrategy, Business.business_name)
        .outerjoin(Business, AiStrategy.business_id == Business.id)
        .filter(AiStrategy.user_id == uid, AiStrategy.type == 'marketing')
        .order_by(AiStrategy.id.desc())
        .limit(5)
        .all()
    )
    strategies = [
        {'strategy': s.strategy, 'created_at': s.created_at, 'business_name': bname or 'Business'}
        for s, bname in raw_strategies
    ]
    return render_template(
        'dashboard/strategy.html',
        page_title='AI Marketing Strategy',
        active_nav='strategy',
        businesses=businesses,
        strategies=strategies,
    )


@app.route('/dashboard/keywords', methods=['GET', 'POST'])
@login_required
def dashboard_keywords():
    uid = session['user_id']
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_keywords'))
        act = request.form.get('action', '')
        if act == 'add_manual':
            kw = sanitize(request.form.get('keyword', ''), 255)
            kw_type = sanitize(request.form.get('type', 'broad'), 20)
            cat = sanitize(request.form.get('category', 'Custom'), 100)
            if kw:
                db.session.add(Keyword(
                    user_id=uid, keyword=kw, type=kw_type,
                    category=cat, est_volume='Manual Entry', is_saved=True,
                ))
                db.session.commit()
                flash('Keyword added.', 'success')
        elif act == 'delete' and request.form.get('id'):
            k = Keyword.query.filter_by(id=int(request.form['id']), user_id=uid).first()
            if k:
                db.session.delete(k)
                db.session.commit()
                flash('Keyword removed.', 'success')
        return redirect(url_for('dashboard_keywords'))

    keywords = Keyword.query.filter_by(user_id=uid).order_by(Keyword.id.desc()).all()
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    return render_template(
        'dashboard/keywords.html',
        page_title='AI Keyword Generator',
        active_nav='keywords',
        keywords=keywords,
        business=business,
    )


@app.route('/dashboard/adcopy', methods=['GET', 'POST'])
@login_required
def dashboard_adcopy():
    uid = session['user_id']
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_adcopy'))
        act = request.form.get('action', '')
        if act == 'save_ad':
            ad = Advertisement(
                user_id=uid,
                campaign_id=int(request.form['campaign_id']) if request.form.get('campaign_id') else None,
                headline=sanitize(request.form.get('headline', ''), 255),
                primary_text=sanitize(request.form.get('primary_text', ''), 1500),
                description=sanitize(request.form.get('description', ''), 500),
                cta=sanitize(request.form.get('cta', 'Learn More'), 100),
            )
            db.session.add(ad)
            db.session.commit()
            log_activity(uid, 'adcopy_saved', 'Saved advertisement copy')
            flash('Ad copy saved to your library!', 'success')
        elif act == 'delete' and request.form.get('id'):
            ad = Advertisement.query.filter_by(id=int(request.form['id']), user_id=uid).first()
            if ad:
                db.session.delete(ad)
                db.session.commit()
                flash('Ad copy deleted.', 'success')
        return redirect(url_for('dashboard_adcopy'))

    ads = Advertisement.query.filter_by(user_id=uid).order_by(Advertisement.id.desc()).all()
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    return render_template(
        'dashboard/adcopy.html',
        page_title='Ad Copy Generator',
        active_nav='adcopy',
        ads=ads,
        business=business,
    )


@app.route('/dashboard/campaigns', methods=['GET', 'POST'])
@login_required
def dashboard_campaigns():
    uid = session['user_id']
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_campaigns'))

        action = request.form.get('action', '')
        if action == 'save_campaign':
            cid = int(request.form['id']) if request.form.get('id') else None
            name = sanitize(request.form.get('name', ''), 200)
            biz_id = int(request.form['business_id']) if request.form.get('business_id') else None
            obj = sanitize(request.form.get('objective', 'awareness'), 100)
            platform = sanitize(request.form.get('platform', 'meta'), 50)
            status = sanitize(request.form.get('status', 'draft'), 20)
            budget = max(0.0, float(request.form.get('budget') or 0))
            notes = sanitize(request.form.get('notes', ''), 1000)

            if not name:
                flash('Campaign Name is required.', 'danger')
                return redirect(url_for('dashboard_campaigns'))

            if cid:
                c = Campaign.query.filter_by(id=cid, user_id=uid).first()
                if c:
                    c.business_id = biz_id
                    c.name = name
                    c.objective = obj
                    c.platform = platform
                    c.status = status
                    c.budget = budget
                    c.notes = notes
                    c.is_demo = True
                    db.session.commit()
                    log_activity(uid, 'campaign_updated', f'Updated campaign: {name}', cid)
                    flash('Campaign updated!', 'success')
            else:
                c = Campaign(
                    user_id=uid, business_id=biz_id, name=name,
                    objective=obj, platform=platform, status=status,
                    budget=budget, notes=notes, is_demo=True,
                )
                if status == 'active':
                    c.impressions = random.randint(1200, 9500)
                    c.clicks = random.randint(35, 320)
                    c.spend = round(budget * 0.25, 2)
                    c.conversions = random.randint(2, 24)
                db.session.add(c)
                db.session.commit()
                log_activity(uid, 'campaign_created', f'Created campaign: {name}', c.id)
                flash('Campaign created! (Demo/Local mode)', 'success')

        elif action == 'save_adset':
            cid = int(request.form.get('campaign_id') or 0)
            owns = Campaign.query.filter_by(id=cid, user_id=uid).first()
            if owns:
                adset = AdSet(
                    campaign_id=cid,
                    name=sanitize(request.form.get('adset_name', 'Ad Set 1'), 200),
                    audience=sanitize(request.form.get('audience', ''), 500),
                    placement=sanitize(request.form.get('placement', 'Feed & Stories'), 200),
                    daily_budget=max(0.0, float(request.form.get('daily_budget') or 0)),
                )
                db.session.add(adset)
                db.session.commit()
                log_activity(uid, 'adset_created', f'Added Ad Set to campaign #{cid}', cid)
                flash('Ad Set added to campaign!', 'success')

        elif action == 'delete_campaign' and request.form.get('id'):
            del_id = int(request.form['id'])
            c = Campaign.query.filter_by(id=del_id, user_id=uid).first()
            if c:
                db.session.delete(c)
                db.session.commit()
                log_activity(uid, 'campaign_deleted', f'Deleted campaign #{del_id}')
                flash('Campaign deleted.', 'success')

        return redirect(url_for('dashboard_campaigns'))

    businesses = Business.query.filter_by(user_id=uid).all()
    raw_campaigns = (
        db.session.query(Campaign, Business.business_name)
        .outerjoin(Business, Campaign.business_id == Business.id)
        .filter(Campaign.user_id == uid)
        .order_by(Campaign.id.desc())
        .all()
    )
    campaigns = [
        {
            'id': c.id, 'name': c.name, 'business_id': c.business_id,
            'business_name': bname, 'objective': c.objective,
            'platform': c.platform, 'budget': c.budget, 'status': c.status,
            'notes': c.notes,
        }
        for c, bname in raw_campaigns
    ]
    raw_adsets = (
        db.session.query(AdSet, Campaign.name)
        .join(Campaign, AdSet.campaign_id == Campaign.id)
        .filter(Campaign.user_id == uid)
        .order_by(AdSet.id.desc())
        .all()
    )
    ad_sets = [
        {
            'name': a.name, 'campaign_name': cname,
            'audience': a.audience, 'placement': a.placement,
            'daily_budget': a.daily_budget,
        }
        for a, cname in raw_adsets
    ]
    editing = None
    if request.args.get('edit'):
        editing = Campaign.query.filter_by(id=int(request.args['edit']), user_id=uid).first()

    return render_template(
        'dashboard/campaigns.html',
        page_title='Campaign Management',
        active_nav='campaigns',
        businesses=businesses,
        campaigns=campaigns,
        ad_sets=ad_sets,
        editing=editing,
    )


@app.route('/dashboard/optimization', methods=['GET', 'POST'])
@login_required
def dashboard_optimization():
    uid = session['user_id']
    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_optimization'))
        rec_id = int(request.form.get('rec_id') or 0)
        decision = request.form.get('decision', '')
        rec = AiRecommendation.query.filter_by(id=rec_id, user_id=uid, status='pending').first()
        if rec and decision in ('approved', 'rejected'):
            now = utcnow()
            if decision == 'approved':
                final_status = 'executed' if META_API_MODE == 'live' else 'approved'
                rec.status = final_status
                rec.approved_at = now
                if final_status == 'executed':
                    rec.executed_at = now
                db.session.commit()
                log_activity(uid, 'optimization_approved', f'Approved AI recommendation #{rec_id} (Mode: {META_API_MODE})', rec.campaign_id)
                flash('Recommendation approved and logged! (Demo mode: no live ad account modified)', 'success')
            else:
                rec.status = 'rejected'
                db.session.commit()
                log_activity(uid, 'optimization_rejected', f'Rejected AI recommendation #{rec_id}', rec.campaign_id)
                flash('Recommendation rejected and logged.', 'info')
        return redirect(url_for('dashboard_optimization'))

    raw_recs = (
        db.session.query(AiRecommendation, Campaign.name)
        .outerjoin(Campaign, AiRecommendation.campaign_id == Campaign.id)
        .filter(AiRecommendation.user_id == uid)
        .order_by(AiRecommendation.id.desc())
        .all()
    )
    recs = [
        {
            'id': r.id, 'campaign_name': cname or 'General',
            'type': r.type, 'recommendation': r.recommendation, 'status': r.status,
        }
        for r, cname in raw_recs
    ]
    logs = ActivityLog.query.filter_by(user_id=uid).order_by(ActivityLog.id.desc()).limit(12).all()

    return render_template(
        'dashboard/optimization.html',
        page_title='AI Campaign Optimization',
        active_nav='optimization',
        recs=recs,
        logs=logs,
    )


@app.route('/dashboard/integrations')
@login_required
def dashboard_integrations():
    uid = session['user_id']
    groq_ok = bool(os.environ.get('GROQ_API_KEY', '').strip())
    safepay_ok = bool(os.environ.get('SAFEPAY_API_KEY', '').strip())
    meta_ok = bool(os.environ.get('META_ACCESS_TOKEN', '').strip())
    meta_oauth_ready = bool(os.environ.get('META_APP_ID', '').strip() and os.environ.get('META_APP_SECRET', '').strip())
    meta_conn = ApiConnection.query.filter_by(user_id=uid, platform='meta').first()
    supabase_url = os.environ.get('VITE_SUPABASE_URL', '').strip()
    return render_template(
        'dashboard/integrations.html',
        page_title='API Integrations',
        active_nav='integrations',
        groq_ok=groq_ok,
        safepay_ok=safepay_ok,
        meta_ok=meta_ok,
        meta_oauth_ready=meta_oauth_ready,
        meta_conn=meta_conn,
        supabase_url=supabase_url,
    )


def _meta_redirect_uri():
    custom = os.environ.get('META_REDIRECT_URI', '').strip()
    if custom:
        return custom
    uri = url_for('meta_oauth_callback', _external=True)
    return uri.replace('http://127.0.0.1:', 'http://localhost:', 1)


@app.route('/auth/meta/connect')
@login_required
def meta_oauth_connect():
    app_id = os.environ.get('META_APP_ID', '').strip()
    if not app_id:
        flash('META_APP_ID is not configured.', 'danger')
        return redirect(url_for('dashboard_integrations'))
    uid = session['user_id']
    serializer = URLSafeTimedSerializer(app.secret_key)
    state = serializer.dumps({'uid': uid, 'nonce': secrets.token_hex(8)}, salt='meta-oauth')
    session['meta_oauth_state'] = state
    redirect_uri = _meta_redirect_uri()
    params = urlencode({
        'client_id': app_id,
        'redirect_uri': redirect_uri,
        'state': state,
        'scope': 'ads_management,ads_read,business_management',
    })
    return redirect(f"https://www.facebook.com/v21.0/dialog/oauth?{params}")


@app.route('/auth/meta/callback')
@login_required
def meta_oauth_callback():
    uid = session['user_id']
    if request.args.get('error'):
        flash(f"Meta authorization cancelled: {request.args.get('error_description', request.args.get('error'))}", 'warning')
        return redirect(url_for('dashboard_integrations'))

    state = request.args.get('state', '')
    saved_state = session.pop('meta_oauth_state', None)
    state_valid = bool(state and saved_state and state == saved_state)
    if not state_valid and state:
        try:
            serializer = URLSafeTimedSerializer(app.secret_key)
            payload = serializer.loads(state, salt='meta-oauth', max_age=600)
            state_valid = (payload.get('uid') == uid)
        except (BadSignature, SignatureExpired):
            state_valid = False

    if not state_valid:
        flash('Invalid OAuth state. Please try connecting again.', 'danger')
        return redirect(url_for('dashboard_integrations'))

    code = request.args.get('code', '')
    app_id = os.environ.get('META_APP_ID', '').strip()
    app_secret = os.environ.get('META_APP_SECRET', '').strip()
    redirect_uri = _meta_redirect_uri()

    try:
        import requests as req_lib
        tok_res = req_lib.get(
            'https://graph.facebook.com/v21.0/oauth/access_token',
            params={
                'client_id': app_id,
                'client_secret': app_secret,
                'redirect_uri': redirect_uri,
                'code': code,
            },
            timeout=15,
        ).json()
        access_token = tok_res.get('access_token')
        if not access_token:
            err = (tok_res.get('error') or {}).get('message', 'Failed to obtain access token.')
            flash(f'Meta OAuth error: {err}', 'danger')
            return redirect(url_for('dashboard_integrations'))

        # Fetch user's ad accounts
        accts_res = req_lib.get(
            'https://graph.facebook.com/v21.0/me/adaccounts',
            params={'fields': 'id,name,account_status,currency', 'access_token': access_token},
            timeout=15,
        ).json()
        accts = accts_res.get('data') or []
        acct_id = accts[0]['id'] if accts else os.environ.get('META_AD_ACCOUNT_ID', '')

        conn = ApiConnection.query.filter_by(user_id=uid, platform='meta').first()
        if not conn:
            conn = ApiConnection(user_id=uid, platform='meta')
            db.session.add(conn)
        conn.access_token = access_token
        conn.account_id = acct_id
        conn.status = 'connected'
        db.session.commit()
        log_activity(uid, 'meta_oauth_connected', f'Connected Meta Ad Account {acct_id}')
        flash(f'Meta Ad Account connected successfully ({acct_id})!', 'success')
    except Exception as exc:
        current_app.logger.error(f'[Meta OAuth Error] {exc}')
        flash('Error connecting to Meta. Please try again.', 'danger')

    return redirect(url_for('dashboard_integrations'))


@app.route('/auth/meta/disconnect', methods=['POST'])
@login_required
def meta_oauth_disconnect():
    if not verify_csrf_soft():
        flash('Security token mismatch.', 'danger')
        return redirect(url_for('dashboard_integrations'))
    uid = session['user_id']
    conn = ApiConnection.query.filter_by(user_id=uid, platform='meta').first()
    if conn:
        db.session.delete(conn)
        db.session.commit()
        log_activity(uid, 'meta_oauth_disconnected', 'Disconnected Meta Ad Account')
        flash('Meta Ad Account disconnected.', 'info')
    return redirect(url_for('dashboard_integrations'))


@app.route('/api/meta/connect-token', methods=['POST'])
@login_required
def api_meta_connect_token():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403
    uid = session['user_id']
    data = request.get_json(silent=True) or {}
    token = sanitize(data.get('access_token', ''), 1000).strip()
    if not token:
        return jsonify({'error': 'Please paste a valid Meta Access Token.'}), 400
    try:
        accts_res = requests.get(
            'https://graph.facebook.com/v21.0/me/adaccounts',
            params={'fields': 'id,name,account_status,currency', 'access_token': token},
            timeout=15,
        ).json()
        if 'error' in accts_res:
            return jsonify({'error': accts_res['error'].get('message', 'Invalid Meta token.')}), 400
        accts = accts_res.get('data') or []
        acct_id = accts[0]['id'] if accts else os.environ.get('META_AD_ACCOUNT_ID', '')
        conn = ApiConnection.query.filter_by(user_id=uid, platform='meta').first()
        if not conn:
            conn = ApiConnection(user_id=uid, platform='meta')
            db.session.add(conn)
        conn.access_token = token
        conn.account_id = acct_id
        conn.status = 'connected'
        db.session.commit()
        log_activity(uid, 'meta_token_connected', f'Connected Meta Ad Account {acct_id} via Token')
        return jsonify({'success': True, 'account_id': acct_id, 'accounts_count': len(accts)})
    except Exception as exc:
        return jsonify({'error': str(exc)}), 502


@app.route('/api/integrations/verify', methods=['POST'])
@login_required
def api_integrations_verify():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403
    service = sanitize((request.get_json(silent=True) or {}).get('service', ''), 30)
    if service == 'groq':
        res = call_groq_ai('Reply with exactly: OK', 'Ping', temperature=0.0, max_tokens=10)
        return jsonify({'connected': res['success'], 'detail': f"Model: {GROQ_MODEL}" if res['success'] else res['content']})
    if service == 'safepay':
        res = create_safepay_checkout(100, 'PKR')
        return jsonify({'connected': res['success'], 'detail': f"Tracker: {res['tracker']}" if res['success'] else res['error']})
    if service == 'meta':
        res = check_meta_connection()
        if res['connected']:
            acct = res['account']
            return jsonify({'connected': True, 'detail': f"{acct.get('name', acct.get('id'))} ({acct.get('currency', '')})"})
        return jsonify({'connected': False, 'detail': res['error']})
    return jsonify({'error': 'Unknown service'}), 400


# ─── AI API Endpoints ─────────────────────────────────────────────────────────
@app.route('/api/ai_strategy', methods=['POST'])
@login_required
def api_ai_strategy():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh and try again.'}), 403

    uid = session['user_id']
    biz_id = int(request.form['business_id']) if request.form.get('business_id') else None
    business = Business.query.filter_by(id=biz_id, user_id=uid).first() if biz_id else None
    if not business:
        business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()

    biz_name = sanitize(request.form.get('business_name') or (business.business_name if business else ''), 200)
    industry = sanitize(request.form.get('industry') or (business.industry if business else ''), 100)
    location = sanitize(request.form.get('location') or (business.location if business else ''), 200)
    products = sanitize(request.form.get('products') or (business.products_services if business else ''), 800)
    audience = sanitize(request.form.get('audience') or (business.target_audience if business else ''), 500)
    goals = sanitize(request.form.get('goals') or (business.marketing_goals if business else ''), 500)
    budget = float(request.form.get('budget') or (business.monthly_budget if business else 0) or 0)
    currency = sanitize(request.form.get('currency') or (business.currency if business else 'PKR'), 10)

    if not biz_name or not products:
        return jsonify({'error': 'Please provide at least Business Name and Products/Services.'}), 400

    system_prompt = (
        "You are a Senior Digital Marketing Strategist. Generate a structured, actionable digital marketing strategy. "
        "Always clearly state that all performance projections, CPCs, and reach estimates are AI-generated estimates and NOT verified market data. "
        "Format your response clearly with sections: 1) Executive Summary, 2) Recommended Platforms, 3) Target Audience Segments, "
        "4) Campaign Objectives, 5) Budget Allocation, and 6) Key Recommendations."
    )
    user_prompt = (
        f"Create a digital marketing strategy for:\n"
        f"- Business Name: {biz_name}\n"
        f"- Industry: {industry}\n"
        f"- Location: {location}\n"
        f"- Products/Services: {products}\n"
        f"- Target Audience: {audience}\n"
        f"- Marketing Objectives: {goals}\n"
        f"- Monthly Budget: {budget} {currency}\n"
    )

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.7, 1600)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    strategy_text = ai_res['content']
    db.session.add(AiStrategy(
        user_id=uid,
        business_id=business.id if business else None,
        strategy=strategy_text,
        type='marketing',
    ))
    db.session.commit()
    log_activity(uid, 'ai_strategy_generated', f'Generated AI marketing strategy for {biz_name}')

    return jsonify({
        'success': True,
        'strategy': strategy_text,
        'fallback': ai_res.get('fallback', False),
        'disclaimer': 'AI-generated estimate: projections are not verified live market data.',
    })


@app.route('/api/ai_keywords', methods=['POST'])
@login_required
def api_ai_keywords():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh and try again.'}), 403

    uid = session['user_id']
    topic = sanitize(request.form.get('topic', ''), 300)
    location = sanitize(request.form.get('location', 'Global'), 100)
    biz_id = int(request.form['business_id']) if request.form.get('business_id') else None

    if not topic:
        return jsonify({'error': 'Please enter a product, service, or business topic.'}), 400

    system_prompt = (
        'You are a Google Ads & Meta Ads Keyword Specialist. Return ONLY valid JSON (no markdown fences) with this exact structure: '
        '{"business_keywords":["..."],"product_keywords":["..."],"service_keywords":["..."],"longtail_keywords":["..."],"negative_keywords":["..."]}. '
        'Provide 5-6 items per array tailored to the location and business. Do NOT claim search volume or CPC is verified.'
    )
    user_prompt = f"Generate advertising keywords for: {topic}. Target location: {location}."

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.6, 1000)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    raw = re.sub(r'^```json\s*|\s*```$', '', ai_res['content'].strip(), flags=re.MULTILINE)
    try:
        parsed = json.loads(raw)
    except Exception:
        parsed = None

    if not isinstance(parsed, dict):
        return jsonify({'error': 'AI returned an unexpected format. Please try again.'}), 502

    kw_map = {
        'business_keywords': ('broad', 'Business'),
        'product_keywords': ('exact', 'Product'),
        'service_keywords': ('phrase', 'Service'),
        'longtail_keywords': ('longtail', 'Long-Tail'),
        'negative_keywords': ('negative', 'Negative'),
    }
    saved_count = 0
    for key, (kw_type, cat) in kw_map.items():
        items = parsed.get(key)
        if isinstance(items, list):
            for kw in items:
                kw_clean = sanitize(str(kw), 255)
                if kw_clean:
                    db.session.add(Keyword(
                        user_id=uid, business_id=biz_id, keyword=kw_clean,
                        type=kw_type, category=cat,
                        est_volume='AI Estimate (Unverified)', is_saved=True,
                    ))
                    saved_count += 1
    db.session.commit()
    log_activity(uid, 'ai_keywords_generated', f'Generated {saved_count} keywords for {topic}')

    return jsonify({
        'success': True,
        'keywords': parsed,
        'saved': saved_count,
        'disclaimer': 'Keywords are AI-generated suggestions. Search volume and CPC are not verified live data.',
    })


@app.route('/api/ai_adcopy', methods=['POST'])
@login_required
def api_ai_adcopy():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh and try again.'}), 403

    uid = session['user_id']
    product = sanitize(request.form.get('product', ''), 300)
    audience = sanitize(request.form.get('audience', 'General Audience'), 200)
    platform = sanitize(request.form.get('platform', 'Meta Ads'), 50)
    tone = sanitize(request.form.get('tone', 'Professional & Persuasive'), 80)

    if not product:
        return jsonify({'error': 'Please enter a product or offer description.'}), 400

    system_prompt = (
        'You are a Senior Direct-Response Copywriter. Return ONLY valid JSON (no markdown fences) with this exact structure: '
        '{"variations":[{"headline":"...","primary_text":"...","description":"...","cta":"..."}]}. '
        'Generate 3 distinct variations with compelling hooks, clear benefits, and strong calls to action.'
    )
    user_prompt = f"Write 3 ad copy variations for {platform}.\nProduct/Offer: {product}\nTarget Audience: {audience}\nTone: {tone}"

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.8, 1200)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    raw = re.sub(r'^```json\s*|\s*```$', '', ai_res['content'].strip(), flags=re.MULTILINE)
    try:
        parsed = json.loads(raw)
    except Exception:
        parsed = None

    if not isinstance(parsed, dict) or not parsed.get('variations'):
        return jsonify({'error': 'AI returned an unexpected format. Please try again.'}), 502

    log_activity(uid, 'ai_adcopy_generated', f'Generated ad copy variations for {product}')
    return jsonify({'success': True, 'variations': parsed['variations']})


@app.route('/api/ai_optimize', methods=['POST'])
@login_required
def api_ai_optimize():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh and try again.'}), 403

    uid = session['user_id']
    cid = int(request.form['campaign_id']) if request.form.get('campaign_id') else None
    if cid:
        campaigns = Campaign.query.filter_by(id=cid, user_id=uid).all()
    else:
        campaigns = Campaign.query.filter_by(user_id=uid).order_by(Campaign.id.desc()).limit(10).all()

    if not campaigns:
        return jsonify({'error': 'No campaigns found to analyze. Create a campaign first.'}), 400

    summary_lines = []
    for c in campaigns:
        ctr = round((c.clicks / c.impressions) * 100, 2) if c.impressions else 0.0
        cpc = round(float(c.spend or 0) / c.clicks, 2) if c.clicks else 0.0
        summary_lines.append(
            f"ID:{c.id} | Name:{c.name} | Platform:{c.platform} | Status:{c.status} | "
            f"Budget:{float(c.budget or 0):.2f} | Spend:{float(c.spend or 0):.2f} | "
            f"Impr:{c.impressions or 0} | Clicks:{c.clicks or 0} | CTR:{ctr:.2f}% | "
            f"CPC:{cpc:.2f} | Conv:{c.conversions or 0} | Demo:{'Yes' if c.is_demo else 'No'}"
        )

    system_prompt = (
        'You are a Paid Ads Optimization Auditor. Analyze the campaign metrics and return ONLY valid JSON (no markdown fences): '
        '{"recommendations":[{"campaign_id":1,"type":"low_ctr|high_cpc|budget|targeting","recommendation":"Clear actionable advice"}]}. '
        'Identify underperforming campaigns, high CPC, low CTR, budget allocation, or audience targeting issues. '
        'Return 2-4 concrete recommendations.'
    )
    user_prompt = "Analyze these campaigns:\n" + "\n".join(summary_lines)

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.5, 1000)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    raw = re.sub(r'^```json\s*|\s*```$', '', ai_res['content'].strip(), flags=re.MULTILINE)
    try:
        parsed = json.loads(raw)
    except Exception:
        parsed = None

    if not isinstance(parsed, dict) or not parsed.get('recommendations'):
        return jsonify({'error': 'AI returned an unexpected format. Please try again.'}), 502

    created = 0
    for rec in parsed['recommendations']:
        rcid = int(rec.get('campaign_id') or campaigns[0].id)
        owns = Campaign.query.filter_by(id=rcid, user_id=uid).first()
        target_cid = owns.id if owns else campaigns[0].id
        text = sanitize(str(rec.get('recommendation') or ''), 1000)
        rtype = sanitize(str(rec.get('type') or 'optimization'), 100)
        if text:
            db.session.add(AiRecommendation(
                user_id=uid, campaign_id=target_cid, type=rtype,
                recommendation=text, status='pending',
            ))
            created += 1
    db.session.commit()
    log_activity(uid, 'ai_optimization_generated', f'Generated {created} pending optimization recommendations')

    return jsonify({
        'success': True,
        'created': created,
        'message': f'{created} recommendations generated and awaiting your approval.',
    })


# ─── OTP Authentication & Onboarding Flow ────────────────────────────────────
@app.route('/api/auth/send-otp', methods=['POST'])
def api_send_otp():
    data = request.get_json(silent=True) or {}
    email = sanitize(data.get('email', '') or request.form.get('email', ''), 191).lower()
    if not email or not re.match(r'^[^@\s]+@[^@\s]+\.[^@\s]+$', email):
        return jsonify({'error': 'Valid email address enter karein.'}), 400

    user = User.query.filter_by(email=email).first()
    if not user:
        default_name = email.split('@')[0].replace('.', ' ').title()[:100] or 'User'
        user = User(
            full_name=default_name,
            email=email,
            password_hash=hash_password(secrets.token_hex(16)),
            role='user',
            is_active=True,
        )
        db.session.add(user)

    otp = f"{random.randint(1000, 9999)}"
    user.otp_code = otp
    user.otp_expires = datetime.fromtimestamp(time.time() + 600, tz=timezone.utc).replace(tzinfo=None)
    db.session.commit()

    real_sent = send_otp_email(email, otp, user.full_name)
    resp = {'success': True, 'message': f'OTP sent to {email}'}
    if not real_sent:
        resp['demo_otp'] = otp  # only shown in demo/dev mode
    return jsonify(resp)


@app.route('/api/auth/verify-otp', methods=['POST'])
def api_verify_otp():
    data = request.get_json(silent=True) or {}
    email = sanitize(data.get('email', '') or request.form.get('email', ''), 191).lower()
    otp = sanitize(data.get('otp', '') or request.form.get('otp', ''), 10).strip()

    if not email or len(otp) != 4:
        return jsonify({'error': 'Please enter your email and 4-digit OTP code.'}), 400

    user = User.query.filter_by(email=email, is_active=True).first()
    now = utcnow()
    if not user or not user.otp_code or user.otp_code != otp or not user.otp_expires or user.otp_expires < now:
        return jsonify({'error': 'Invalid or expired 4-digit OTP code.'}), 400

    user.otp_code = None
    user.otp_expires = None
    user.last_login = now
    db.session.commit()

    session['user_id'] = user.id
    session['user_name'] = user.full_name
    session['user_email'] = user.email
    session['user_role'] = user.role

    log_activity(user.id, 'otp_login', f'Verified 4-digit OTP for {email}')
    has_campaign = Campaign.query.filter_by(user_id=user.id).first() is not None
    next_url = url_for('dashboard_index') if has_campaign else url_for('onboarding')

    return jsonify({'success': True, 'redirect': next_url})


@app.route('/onboarding')
@login_required
def onboarding():
    uid = session['user_id']
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    return render_template(
        'onboarding.html',
        page_title='AI Onboarding Assistant',
        business=business,
    )


@app.route('/api/onboarding/generate', methods=['POST'])
@login_required
def api_onboarding_generate():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    data = request.get_json(silent=True) or {}
    biz_name = sanitize(data.get('business_name', ''), 200)
    product = sanitize(data.get('product', ''), 600)
    goal = sanitize(data.get('goal', 'Sales'), 100)
    budget = float(data.get('budget') or 5000)

    if not biz_name or not product:
        return jsonify({'error': 'Business name and product/service are required.'}), 400

    system_prompt = (
        'You are AdminAI, a friendly Pakistani marketing assistant. '
        'IMPORTANT LANGUAGE RULE: Your conversational messages, greetings, and explanations MUST be in Roman Urdu (Urdu written in English letters, e.g. "Bohat acha!", "Aapki strategy tayyar hai"). '
        'However, all technical marketing terms, ad copy, keywords, hashtags, and JSON field values must remain in English. '
        'Return ONLY valid JSON (no markdown fences) with this exact structure: '
        '{"ad_copy":{"headline":"...","primary_text":"...","description":"...","cta":"Shop Now|Learn More|Sign Up"},'
        '"keywords":["kw1","kw2","kw3","kw4","kw5"],'
        '"hashtags":["#tag1","#tag2","#tag3","#tag4","#tag5"],'
        '"audience":{"age_range":"22-45","location":"Pakistan (Major Cities)","interests":"...","summary":"..."},'
        '"strategy_summary":"2-3 sentences in Roman Urdu explaining the campaign plan."}'
    )
    user_prompt = (
        f"Business Name: {biz_name}\n"
        f"Product/Service: {product}\n"
        f"Main Goal: {goal}\n"
        f"Monthly Ad Budget: PKR {budget:.0f}\n"
        "Generate a high-converting Meta & Instagram campaign strategy report."
    )

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.7, 1100)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    raw = re.sub(r'^```json\s*|\s*```$', '', ai_res['content'].strip(), flags=re.MULTILINE)
    try:
        parsed = json.loads(raw)
    except Exception:
        parsed = None

    if not isinstance(parsed, dict) or 'ad_copy' not in parsed:
        return jsonify({'error': 'AI returned an unexpected format. Please try again.'}), 502

    # Flatten audience summary for easier frontend use
    aud = parsed.get('audience', {})
    audience_text = aud.get('summary', '') if isinstance(aud, dict) else str(aud)

    return jsonify({
        'success': True,
        'ad_copy': parsed.get('ad_copy', {}),
        'keywords': parsed.get('keywords', []),
        'hashtags': parsed.get('hashtags', []),
        'audience': audience_text,
        'strategy_summary': parsed.get('strategy_summary', ''),
    })


@app.route('/api/onboarding/regenerate_copy', methods=['POST'])
@login_required
def api_onboarding_regenerate_copy():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    data = request.get_json(silent=True) or {}
    biz_name = sanitize(data.get('business_name', ''), 200)
    product = sanitize(data.get('product', ''), 600)
    goal = sanitize(data.get('goal', 'Sales'), 100)

    system_prompt = (
        'You are a Senior Direct-Response Copywriter. Return ONLY valid JSON (no markdown fences): '
        '{"headline":"...","primary_text":"...","description":"...","cta":"Shop Now|Learn More|Get Offer"}'
    )
    user_prompt = f"Rewrite a fresh, punchy ad copy for {biz_name} selling {product}. Goal: {goal}."

    ai_res = call_groq_ai(system_prompt, user_prompt, 0.9, 500)
    if not ai_res['success']:
        return jsonify({'error': ai_res['content']}), 502

    raw = re.sub(r'^```json\s*|\s*```$', '', ai_res['content'].strip(), flags=re.MULTILINE)
    try:
        parsed = json.loads(raw)
    except Exception:
        parsed = None

    if not isinstance(parsed, dict) or 'headline' not in parsed:
        return jsonify({'error': 'Could not regenerate ad copy. Please try again.'}), 502

    return jsonify({'success': True, 'ad_copy': parsed})


@app.route('/api/onboarding/launch', methods=['POST'])
@login_required
def api_onboarding_launch():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    uid = session['user_id']
    biz_name = sanitize(request.form.get('business_name', ''), 200)
    product = sanitize(request.form.get('product', ''), 600)
    goal = sanitize(request.form.get('goal', 'sales'), 100)
    budget = max(500.0, float(request.form.get('budget') or 5000))
    platform = sanitize(request.form.get('platform', 'meta'), 50)
    audience_summary = sanitize(request.form.get('audience', ''), 500)

    # Parse ad_copy JSON sent from frontend
    ad_copy_raw = request.form.get('ad_copy', '{}')
    try:
        ad_copy = json.loads(ad_copy_raw)
    except Exception:
        ad_copy = {}
    headline = sanitize(ad_copy.get('headline', request.form.get('headline', '')), 255)
    primary_text = sanitize(ad_copy.get('primary_text', request.form.get('primary_text', '')), 1500)
    description = sanitize(ad_copy.get('description', request.form.get('description', '')), 500)
    cta = sanitize(ad_copy.get('cta', request.form.get('cta', 'Learn More')), 100)

    keywords_raw = request.form.get('keywords', '[]')
    media_name = ''
    media_file = request.files.get('media')
    if media_file and media_file.filename and allowed_file(media_file.filename):
        ext = media_file.filename.rsplit('.', 1)[1].lower()
        safe_name = f"campaign_{secrets.token_hex(8)}.{ext}"
        save_path = os.path.join(app.config['UPLOAD_FOLDER'], safe_name)
        media_file.save(save_path)
        media_name = safe_name

    if not biz_name or not headline:
        return jsonify({'error': 'Missing business or ad copy details.'}), 400

    # Save/create Business Profile
    biz = Business(
        user_id=uid,
        business_name=biz_name,
        products_services=product,
        marketing_goals=goal,
        target_audience=audience_summary,
        monthly_budget=budget,
        currency='PKR',
    )
    db.session.add(biz)
    db.session.flush()

    # Save Keywords
    try:
        kw_list = json.loads(keywords_raw)
        if isinstance(kw_list, list):
            for kw in kw_list[:15]:
                kw_clean = sanitize(str(kw), 255)
                if kw_clean:
                    db.session.add(Keyword(
                        user_id=uid, business_id=biz.id, keyword=kw_clean,
                        type='broad', category='AI Onboarding',
                        est_volume='AI Estimate (Unverified)', is_saved=True,
                    ))
    except Exception:
        pass

    # Calculate Safepay Bill
    platform_fee = round(budget * 0.10, 2)
    total_amount = round(budget + platform_fee, 2)
    tx_ref = 'SP-' + secrets.token_hex(4).upper()

    # Create Active Campaign with initial live-ready metrics
    impressions = random.randint(2400, 8800)
    clicks = random.randint(65, 290)
    spend = round(budget * 0.12, 2)
    conversions = random.randint(4, 22)

    campaign = Campaign(
        user_id=uid,
        business_id=biz.id,
        name=f"{biz_name} - {goal.title()} Campaign",
        objective=goal.lower(),
        platform=platform,
        status='active',
        budget=budget,
        spend=spend,
        impressions=impressions,
        clicks=clicks,
        conversions=conversions,
        notes=f"{headline} | {primary_text[:200]}",
        media_url=media_name or None,
        platform_fee=platform_fee,
        payment_status='paid',
        is_demo=True,
    )
    db.session.add(campaign)
    db.session.flush()

    db.session.add(Advertisement(
        user_id=uid,
        campaign_id=campaign.id,
        headline=headline,
        primary_text=primary_text,
        description=description,
        cta=cta,
        media_url=media_name or None,
    ))

    db.session.add(Payment(
        user_id=uid,
        campaign_id=campaign.id,
        ad_budget=budget,
        platform_fee=platform_fee,
        total_amount=total_amount,
        currency='PKR',
        gateway='safepay_sandbox',
        transaction_ref=tx_ref,
        status='paid',
    ))

    db.session.commit()
    log_activity(uid, 'safepay_payment_confirmed', f'Paid PKR {total_amount:,.0f} via Safepay Sandbox ({tx_ref})', campaign.id)
    log_activity(uid, 'campaign_launched', f'Launched {campaign.name} on {platform}', campaign.id)

    return jsonify({
        'success': True,
        'transaction_ref': tx_ref,
        'redirect': url_for('dashboard_index'),
    })



# ─── AI Chat Page & API ───────────────────────────────────────────────────────
@app.route('/dashboard/chat')
@login_required
def dashboard_chat():
    uid = session['user_id']
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    user = db.session.get(User, uid)
    saved_language = getattr(user, 'preferred_language', None) if user else None
    business_json = None
    if business:
        business_json = {
            'id': business.id,
            'business_name': business.business_name,
            'business_category': getattr(business, 'business_category', '') or '',
            'industry': business.industry or '',
            'products_services': business.products_services or '',
            'target_audience': business.target_audience or '',
            'target_country': getattr(business, 'target_country', '') or '',
            'target_city': getattr(business, 'target_city', '') or '',
            'website_url': business.website_url or '',
            'contact_number': getattr(business, 'contact_number', '') or '',
            'monthly_budget': float(business.monthly_budget or 0),
            'currency': business.currency or 'PKR',
            'marketing_goals': business.marketing_goals or '',
        }
    return render_template(
        'dashboard/chat.html',
        page_title='AI Campaign Assistant',
        active_nav='chat',
        business=business,
        business_json=business_json,
        saved_language=saved_language,
    )


@app.route('/api/ai/set-language', methods=['POST'])
@login_required
def api_set_language():
    uid = session['user_id']
    data = request.get_json(silent=True) or {}
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403
    lang = sanitize(data.get('language', ''), 10).lower()
    if lang in ('en', 'ur'):
        user = db.session.get(User, uid)
        if user:
            try:
                user.preferred_language = lang
                db.session.commit()
            except Exception:
                db.session.rollback()
    return jsonify({'success': True})


@app.route('/api/ai/chat', methods=['POST'])
@login_required
def api_ai_chat():
    uid = session['user_id']
    data = request.get_json(silent=True) or {}

    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh.'}), 403

    user_message = sanitize(data.get('message', ''), 1500)
    history = data.get('history', [])
    language = sanitize(data.get('language', 'auto'), 10).lower()
    phase = sanitize(data.get('phase', 'chat'), 30)

    if not user_message:
        return jsonify({'error': 'Please enter a message.'}), 400

    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    if not business:
        msg = (
            "Pehle apni **Business Profile** banayein! Sidebar mein 'Business Profile' par click karein."
            if language == 'ur'
            else "Please create your **Business Profile** first. Click 'Business Profile' in the sidebar."
        )
        return jsonify({'success': True, 'response': msg, 'require_business': True})

    biz_context = (
        f"Business: {business.business_name} | "
        f"Category: {getattr(business,'business_category','') or business.industry or 'N/A'} | "
        f"Products/Services: {business.products_services or 'N/A'} | "
        f"Target Audience: {business.target_audience or 'N/A'} | "
        f"Country: {getattr(business,'target_country','') or 'Pakistan'} | "
        f"City: {getattr(business,'target_city','') or 'N/A'} | "
        f"Budget: {business.monthly_budget} {business.currency}/month | "
        f"Goals: {business.marketing_goals or 'N/A'}"
    )

    if language == 'ur':
        lang_rule = ("CRITICAL LANGUAGE RULE: Respond 100% in Roman Urdu (Urdu in English script). "
                     "Only use English for technical terms like CTR, CPM, Reels, CTA.")
    else:
        lang_rule = "Respond in clear, professional English only."

    if phase == 'strategy':
        system_prompt = (
            "You are AdMindAI — an expert Meta Ads Campaign Strategist. "
            "Generate a COMPLETE, STRUCTURED campaign strategy in this EXACT format:\n\n"
            "**Campaign Name:** [name]\n"
            "**Campaign Objective:** [awareness/traffic/leads/sales]\n"
            "**Campaign Strategy:** [2-3 sentence overview]\n"
            "**Target Audience:** [detailed]\n"
            "**Target Locations:** [country/city]\n"
            "**Age Group:** [min-max]\n"
            "**Audience Interests:** [comma-separated]\n"
            "**Daily Budget:** [amount with currency]\n"
            "**Total Budget:** [amount]\n"
            "**Campaign Duration:** [X days]\n"
            "**Number of Ad Sets:** [number]\n"
            "**Number of Ads:** [number]\n"
            "**Ad Headlines:** [3 options]\n"
            "**Primary Text:** [compelling copy, 2-3 sentences]\n"
            "**Ad Description:** [short description]\n"
            "**CTA Recommendation:** [Shop Now / Learn More / Send Message]\n\n"
            f"{lang_rule}\n\nBUSINESS CONTEXT:\n{biz_context}"
        )
    else:
        system_prompt = (
            "You are AdMindAI — a Meta Ads Campaign Assistant. "
            "ONLY discuss Meta Ads campaigns, strategy, ad copy, targeting, creatives, and budgets. "
            "Refuse off-topic questions politely and redirect to campaign creation.\n\n"
            "CAMPAIGN INFO TO COLLECT (one question at a time):\n"
            "1. Product/service to advertise\n2. Campaign objective\n3. Target audience\n"
            "4. Target country/city\n5. Age group\n6. Budget\n7. Campaign duration\n"
            "8. Product USP / what makes it special\n9. Any offers or promotions\n10. Expected results\n\n"
            "When you have enough info (5+ answers), say: 'Great! I have enough information. Click **Generate Strategy** below to get your complete campaign plan.'\n\n"
            f"{lang_rule}\n\nBUSINESS CONTEXT (skip questions already answered):\n{biz_context}"
        )

    messages = [{'role': 'system', 'content': system_prompt}]
    for h in history[-10:]:
        role = h.get('role', 'user')
        content = sanitize(h.get('content', ''), 1000)
        if role in ('user', 'assistant') and content:
            messages.append({'role': role, 'content': content})
    messages.append({'role': 'user', 'content': user_message})

    result = call_groq_messages(messages, temperature=0.7, max_tokens=1400)
    if result['success']:
        ai_response = result['content']
        # Detect if AI says to generate strategy
        strategy_ready = any(phrase in ai_response.lower() for phrase in [
            'generate strategy', 'click generate', 'enough information', 'complete campaign plan'
        ])
        log_activity(uid, 'ai_chat', f'Campaign chat: {user_message[:50]}…')
        return jsonify({'success': True, 'response': ai_response, 'strategy_ready': strategy_ready})
    return jsonify({'error': result['content']}), 502


    # Accept CSRF from JSON body or header
    csrf_ok = verify_csrf_soft()
    if not csrf_ok:
        return jsonify({'error': 'Invalid CSRF token. Please refresh.'}), 403

    user_message = sanitize(data.get('message', ''), 1500)
    history = data.get('history', [])
    language = sanitize(data.get('language', 'auto'), 10).lower()

    if not user_message:
        return jsonify({'error': 'Please enter a message.'}), 400

    # Load business context — require Business Profile first
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    if not business:
        msg = (
            "Pehle apni **Business Profile** banayein! Business details ke bina main aapke liye campaign nahi bana sakta. "
            "Upar 'Create Business Profile' button par click karein."
            if language == 'ur'
            else "Please create your **Business Profile** first before chatting about campaigns. Click 'Create Business Profile' to get started."
        )
        return jsonify({'success': True, 'response': msg, 'require_business': True})

    biz_context = (
        f"User's Business: {business.business_name}\n"
        f"Industry: {business.industry or 'Not specified'}\n"
        f"Products/Services: {business.products_services or 'Not specified'}\n"
        f"Target Audience: {business.target_audience or 'Not specified'}\n"
        f"Monthly Budget: {business.monthly_budget} {business.currency}\n"
        f"Marketing Goals: {business.marketing_goals or 'Not specified'}\n"
    )

    if language == 'ur':
        lang_instruction = (
            "CRITICAL LANGUAGE RULE: The user explicitly selected URDU (Roman Urdu). "
            "You MUST respond 100% in Roman Urdu (Urdu written in English letters). "
            "Do NOT reply in English prose (except standard Meta Ads terms like CTR, CPM, Reels, or ad copy headlines if requested)."
        )
    elif language == 'en':
        lang_instruction = (
            "CRITICAL LANGUAGE RULE: The user explicitly selected ENGLISH. "
            "You MUST respond 100% in clear, professional English. Do NOT use Urdu."
        )
    else:
        lang_instruction = (
            "LANGUAGE RULE: If the user writes in Roman Urdu, respond in Roman Urdu. "
            "If the user writes in English, respond in English."
        )

    system_prompt = (
        "You are AdMindAI — an expert Meta Ads (Facebook & Instagram) Campaign Assistant. "
        "\n\nSTRICT TOPIC RULE (MANDATORY): "
        "You MUST ONLY talk about ad campaigns (Meta Ads, campaign strategy, ad copy, target audience, budgets, photo/video ad creatives, views/clicks, and campaign optimization). "
        "If the user asks about ANYTHING unrelated to ad campaigns (such as coding, weather, politics, jokes, general knowledge, recipes, personal chat, etc.), "
        "politely refuse in their selected language and tell them you only discuss ad campaigns and how to grow their business with ads."
        f"\n\n{lang_instruction}"
        "\n\nBEHAVIOR RULES: "
        "1) Be conversational, concise, helpful, and focused on campaigns. "
        "2) Ask one follow-up question at a time when collecting campaign details. "
        "3) Suggest practical ways to increase ad views, clicks, and conversions. "
        "4) Always be honest — never guarantee specific ROI. "
        "5) Format responses clearly with bullet points and bold text where helpful. "
        f"\n\nUSER BUSINESS CONTEXT:\n{biz_context}"
    )

    # Build messages array with history
    messages = [{'role': 'system', 'content': system_prompt}]
    for h in history[-8:]:  # Keep last 8 messages for context
        role = h.get('role', 'user')
        content = sanitize(h.get('content', ''), 1000)
        if role in ('user', 'assistant') and content:
            messages.append({'role': role, 'content': content})
    messages.append({'role': 'user', 'content': user_message})

    # Call Groq AI with full conversation history
    result = call_groq_messages(messages, temperature=0.7, max_tokens=1200)
    if result['success']:
        ai_response = result['content']
        log_activity(uid, 'ai_chat', f'Chat message: {user_message[:50]}…')
        return jsonify({'success': True, 'response': ai_response})
    return jsonify({'error': result['content']}), 502


@app.route('/api/ai/analyze-media', methods=['POST'])
@login_required
def api_ai_analyze_media():
    uid = session['user_id']
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token. Please refresh.'}), 403

    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    language = sanitize(request.form.get('language', 'en'), 10).lower()
    if not business:
        msg = (
            'Pehle apni Business Profile banayein, phir photos aur videos upload karein.'
            if language == 'ur'
            else 'Please create your Business Profile first before uploading campaign media.'
        )
        return jsonify({'error': msg}), 400

    uploaded_files = request.files.getlist('files')
    if not uploaded_files:
        return jsonify({'error': 'Please select at least one photo or video.'}), 400

    saved_items = []
    skipped = []
    video_exts = {'mp4', 'mov', 'webm'}
    for f in uploaded_files[:10]:  # up to 10 files per batch
        if not f or not f.filename:
            continue
        if not allowed_file(f.filename):
            skipped.append(f.filename)
            continue
        ext = f.filename.rsplit('.', 1)[1].lower()
        media_type = 'video' if ext in video_exts else 'image'
        safe_name = f"chat_{uid}_{secrets.token_hex(6)}.{ext}"
        save_path = os.path.join(app.config['UPLOAD_FOLDER'], safe_name)
        f.save(save_path)
        size_b = os.path.getsize(save_path)
        size_kb = round(size_b / 1024, 1)

        asset = MediaAsset(
            user_id=uid,
            filename=safe_name,
            original_name=sanitize(f.filename, 200),
            file_type=media_type,
            file_size=size_b,
        )
        db.session.add(asset)
        db.session.flush()

        saved_items.append({
            'id': asset.id,
            'original_name': sanitize(f.filename, 120),
            'saved_name': safe_name,
            'type': media_type,
            'ext': ext,
            'size_kb': size_kb,
            'url': url_for('static', filename=f'uploads/{safe_name}') if not IS_VERCEL else '',
        })

    if not saved_items:
        return jsonify({'error': 'Unsupported file type. Allowed: PNG, JPG, WEBP, GIF, MP4, MOV, WEBM.'}), 400

    lang_rule = (
        "Write all explanations, view_suggestion, warning, and overall_recommendation in Roman Urdu (Urdu in English script). "
        "Keep ad headlines, primary_text, CTA, and targeting keywords catchy and ad-ready."
        if language == 'ur'
        else "Write everything in clear, professional English."
    )
    media_summary = "\n".join(
        f"- {idx+1}. [{item['type'].upper()}] {item['original_name']} ({item['size_kb']} KB, .{item['ext']})"
        for idx, item in enumerate(saved_items)
    )
    prompt = (
        f"Business: {business.business_name} | Category: {getattr(business, 'business_category', '') or business.industry or 'General'} | "
        f"Products: {business.products_services or 'General'} | "
        f"Target Audience: {business.target_audience or 'General'} | Goal: {business.marketing_goals or 'Sales & Views'}\n\n"
        f"The user uploaded {len(saved_items)} campaign creative(s):\n{media_summary}\n\n"
        f"{lang_rule}\n"
        "Return ONLY valid JSON (no markdown tables, no HTML tags like <br>, no extra text) in this exact schema:\n"
        "{\n"
        '  "items": [\n'
        "    {\n"
        '      "index": 1,\n'
        '      "headline": "Short catchy Ad Headline (max 45 chars)",\n'
        '      "primary_text": "2-sentence engaging ad caption/copy for the post",\n'
        '      "description": "Short 1-line ad link description",\n'
        '      "keywords": ["keyword 1", "keyword 2", "keyword 3", "keyword 4", "keyword 5", "keyword 6"],\n'
        '      "cta": "Choose the best CTA for this business type: Book Now / Get Quote / Send WhatsApp Message / Contact Us (for services like landscaping, real estate, salons, clinics) OR Shop Now / Learn More (for products/ecommerce)",\n'
        '      "placement": "Instagram & Facebook Reels",\n'
        '      "est_views": "2,500 - 8,000+ est. views/week",\n'
        '      "view_suggestion": "Specific 3-second hook & view-boosting tip for this creative",\n'
        '      "warning": "Any aspect ratio, audio, or CTA warning (or empty string if none)"\n'
        "    }\n"
        "  ],\n"
        '  "overall_recommendation": "Brief 2-sentence recommendation on which creative to run first"\n'
        "}"
    )
    ai_res = call_groq_messages(
        [
            {'role': 'system', 'content': f"You are AdMindAI Meta Ads Creative, Headline, Keyword & View Optimization Expert. Return ONLY valid JSON. {lang_rule}"},
            {'role': 'user', 'content': prompt},
        ],
        temperature=0.65,
        max_tokens=1500,
    )

    parsed_items = []
    overall_rec = ''
    if ai_res['success']:
        raw = ai_res['content'].strip()
        if raw.startswith('```'):
            raw = re.sub(r'^```(?:json)?\s*', '', raw)
            raw = re.sub(r'\s*```$', '', raw)
        try:
            parsed_json = json.loads(raw)
            parsed_items = parsed_json.get('items', [])
            overall_rec = parsed_json.get('overall_recommendation', '')
        except Exception:
            parsed_items = []

    # Merge AI results or structured fallback into saved_items
    biz_prod = business.products_services or business.business_name
    for idx, item in enumerate(saved_items):
        ai_item = parsed_items[idx] if idx < len(parsed_items) and isinstance(parsed_items[idx], dict) else {}
        is_vid = item['type'] == 'video'

        headline = sanitize(ai_item.get('headline', ''), 120) or (
            f"{business.business_name} — Special Offer!"
        )
        primary_text = sanitize(ai_item.get('primary_text', ''), 600) or (
            f"Discover {biz_prod} at {business.business_name}. Order today for fast delivery and top quality!"
        )
        description = sanitize(ai_item.get('description', ''), 200) or (
            f"Limited time offer on {business.business_name}"
        )
        keywords = ai_item.get('keywords')
        if not isinstance(keywords, list) or not keywords:
            base_kw = [business.business_name, getattr(business, 'business_category', '') or business.industry or 'Online Shopping',
                       'Meta Ads', 'Trending Products', 'Best Deals', 'Special Offer']
            keywords = [k for k in base_kw if k][:6]
        else:
            keywords = [sanitize(str(k), 50) for k in keywords[:8] if str(k).strip()]

        biz_text = f"{getattr(business, 'business_category', '')} {business.industry} {business.products_services} {business.business_name}".lower()
        is_service = any(w in biz_text for w in (
            'landscap', 'service', 'salon', 'clinic', 'real estate', 'agency', 'consult',
            'repair', 'clean', 'design', 'construct', 'garden', 'lawn', 'book', 'appointment', 'tour', 'travel'
        ))
        default_cta = 'Book Now' if is_service else ('Shop Now' if not is_vid else 'Learn More')
        cta = sanitize(ai_item.get('cta', ''), 50) or default_cta
        placement = sanitize(ai_item.get('placement', ''), 100) or (
            'Instagram & Facebook Reels / Stories (9:16)' if is_vid else 'Facebook & Instagram Feed (1:1 / 4:5)'
        )
        est_views = sanitize(ai_item.get('est_views', ''), 80) or (
            '3,000 - 10,000+ est. views' if is_vid else '1,500 - 5,000+ est. views'
        )
        view_suggestion = sanitize(ai_item.get('view_suggestion', ''), 500) or (
            (
                'Reels aur Stories (9:16) par chalayein. Pehle 3 seconds mein strong hook, bold text aur clear offer dikhayein taake zyada views aayein.'
                if is_vid else
                'Feed par clear product photo, bold headline overlay aur "Shop Now" button ke sath chalayein.'
            ) if language == 'ur' else (
                'Run on Reels & Stories (9:16 vertical) with a strong 3-second visual hook and captions to maximize views.'
                if is_vid else
                'Run on Facebook & Instagram Feed with crisp contrast, value text, and a clear CTA.'
            )
        )
        warning = sanitize(ai_item.get('warning', ''), 300)

        item.update({
            'headline': headline,
            'primary_text': primary_text,
            'description': description,
            'keywords': keywords,
            'cta': cta,
            'placement': placement,
            'est_views': est_views,
            'view_suggestion': view_suggestion,
            'warning': warning,
        })

        # Persist AI fields on MediaAsset
        asset_obj = db.session.get(MediaAsset, item['id'])
        if asset_obj:
            asset_obj.ai_headline = headline[:255]
            asset_obj.ai_primary_text = primary_text
            asset_obj.ai_description = description
            asset_obj.ai_cta = cta[:100]
            asset_obj.ai_placement = placement[:100]
            asset_obj.ai_quality_feedback = view_suggestion

    if not overall_rec:
        overall_rec = (
            f"{saved_items[0]['original_name']} ko pehle test karein aur suggested keywords ke sath campaign launch karein."
            if language == 'ur'
            else f"Start by testing {saved_items[0]['original_name']} with the suggested targeting keywords and CTA."
        )

    db.session.commit()
    log_activity(uid, 'ai_media_analysis', f'Analyzed {len(saved_items)} uploaded creative(s)')
    return jsonify({
        'success': True,
        'files': saved_items,
        'skipped': skipped,
        'overall_recommendation': overall_rec,
    })


@app.route('/api/ai/launch-from-chat', methods=['POST'])
@login_required
def api_ai_launch_from_chat():
    uid = session['user_id']
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    data = request.get_json(silent=True) or {}
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    if not business:
        return jsonify({'error': 'Please create your Business Profile first.'}), 400

    headline = sanitize(data.get('headline', ''), 255) or f"{business.business_name} Campaign"
    primary_text = sanitize(data.get('primary_text', ''), 1500)
    description = sanitize(data.get('description', ''), 500)
    cta = sanitize(data.get('cta', 'Book Now'), 100)
    dest_type = sanitize(data.get('destination_type', 'website'), 30)
    dest_val = sanitize(data.get('destination_value', ''), 500)
    media_url = sanitize(data.get('media_url', ''), 300) or None
    media_type = sanitize(data.get('media_type', 'image'), 20)
    keywords = data.get('keywords') or []
    budget = max(500.0, float(data.get('budget') or business.monthly_budget or 5000))

    camp_name = sanitize(data.get('campaign_name', ''), 200) or f"{business.business_name} - {cta} Ad"
    notes = f"CTA: {cta} | Destination ({dest_type}): {dest_val or 'N/A'}"

    campaign = Campaign(
        user_id=uid,
        business_id=business.id,
        name=camp_name,
        objective='leads' if cta in ('Book Now', 'Get Quote', 'Send WhatsApp Message', 'Contact Us') else 'sales',
        platform='meta',
        status='draft',
        budget=budget,
        daily_budget=round(budget / 7, 2),
        media_url=media_url,
        notes=notes,
        payment_status='unpaid',
        is_demo=(META_API_MODE == 'demo'),
    )
    db.session.add(campaign)
    db.session.flush()

    db.session.add(Advertisement(
        user_id=uid,
        campaign_id=campaign.id,
        name=camp_name,
        headline=headline,
        primary_text=primary_text,
        description=description,
        cta=cta,
        media_url=media_url,
        ad_type=media_type,
        status='draft',
    ))

    if isinstance(keywords, list):
        for kw in keywords[:10]:
            kw_clean = sanitize(str(kw), 255)
            if kw_clean:
                db.session.add(Keyword(
                    user_id=uid,
                    business_id=business.id,
                    keyword=kw_clean,
                    type='broad',
                    category='AI Chat Creative',
                    is_saved=True,
                ))

    db.session.commit()
    log_activity(uid, 'campaign_created', f'Created campaign from AI Chat: {camp_name}', campaign.id)
    return jsonify({
        'success': True,
        'campaign_id': campaign.id,
        'redirect': url_for('dashboard_payments', campaign_id=campaign.id),
    })


# ─── Payments ─────────────────────────────────────────────────────────────────
@app.route('/dashboard/payments')
@login_required
def dashboard_payments():
    uid = session['user_id']
    payments = Payment.query.filter_by(user_id=uid).order_by(Payment.id.desc()).all()
    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    pending_campaign = None
    cid = request.args.get('campaign_id')
    if cid and cid.isdigit():
        pending_campaign = Campaign.query.filter_by(id=int(cid), user_id=uid).first()
    return render_template(
        'dashboard/payments.html',
        page_title='Payments & Billing',
        active_nav='payments',
        payments=payments,
        business=business,
        pending_campaign=pending_campaign,
    )


@app.route('/api/payment/initiate', methods=['POST'])
@login_required
def api_payment_initiate():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    uid = session['user_id']
    data = request.get_json(silent=True) or {}
    plan = sanitize(data.get('plan', 'pro'), 50)
    amount = max(100.0, float(data.get('amount', 4999)))
    campaign_id = data.get('campaign_id')
    if campaign_id:
        try:
            campaign_id = int(campaign_id)
        except (TypeError, ValueError):
            campaign_id = None

    commission_pct = float(os.environ.get('VITE_PLATFORM_COMMISSION_PERCENT', '10') or 10)
    platform_fee = round(amount * (commission_pct / 100.0), 2)
    total = round(amount + platform_fee, 2)

    order_id = f"ADM-{uid}-{secrets.token_hex(3).upper()}"
    back_url = url_for('dashboard_payments', _external=True)
    sp = create_safepay_checkout(total, 'PKR', order_id=order_id, redirect_url=back_url, cancel_url=back_url)
    if not sp.get('success'):
        return jsonify({'error': sp.get('error', 'Safepay initialization failed.')}), 502

    tx_ref = sp['tracker']
    payment = Payment(
        user_id=uid,
        campaign_id=campaign_id,
        ad_budget=amount,
        platform_fee=platform_fee,
        total_amount=total,
        currency='PKR',
        gateway='safepay_sandbox',
        transaction_ref=tx_ref,
        status='pending',
    )
    db.session.add(payment)
    db.session.commit()
    log_activity(uid, 'payment_initiated', f'SafePay Sandbox: {plan} plan PKR {total} ({tx_ref})')

    return jsonify({
        'success': True,
        'transaction_ref': tx_ref,
        'checkout_url': sp['checkout_url'],
        'amount': total,
        'plan': plan,
        'status': 'pending',
        'message': 'Safepay Sandbox checkout initialized. Complete payment and verify status.',
    })


@app.route('/api/payment/verify', methods=['POST'])
@login_required
def api_payment_verify():
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    uid = session['user_id']
    data = request.get_json(silent=True) or {}
    tracker = sanitize(data.get('tracker', ''), 100)
    if not tracker:
        return jsonify({'error': 'Transaction tracker is required.'}), 400

    payment = Payment.query.filter_by(user_id=uid, transaction_ref=tracker).first()
    if not payment:
        return jsonify({'error': 'Transaction not found.'}), 404

    res = verify_safepay_tracker(tracker)
    if res.get('paid'):
        payment.status = 'paid'
        if payment.campaign_id:
            camp = Campaign.query.filter_by(id=payment.campaign_id, user_id=uid).first()
            if camp:
                camp.payment_status = 'paid'
                camp.status = 'active'
                for ad in Advertisement.query.filter_by(campaign_id=camp.id, user_id=uid).all():
                    ad.status = 'active'
        db.session.commit()
        log_activity(uid, 'payment_verified', f'Verified Safepay payment {tracker}', payment.campaign_id)
        return jsonify({'success': True, 'status': 'paid', 'message': 'Payment verified as PAID by Safepay.'})

    return jsonify({
        'success': True,
        'status': payment.status,
        'safepay_state': res.get('state', 'PENDING'),
        'message': f"Safepay status is {res.get('state', 'PENDING')}. Complete checkout first.",
    })


@app.route('/api/payment/sandbox-complete', methods=['POST'])
@login_required
def api_payment_sandbox_complete():
    """Complete a Sandbox test payment (Ad Budget + 10% Platform Fee) and activate campaign."""
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    uid = session['user_id']
    data = request.get_json(silent=True) or {}
    if os.environ.get('SAFEPAY_ENV', 'sandbox').strip() != 'sandbox':
        return jsonify({'error': 'Sandbox completion is only allowed in Sandbox mode.'}), 403

    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    currency = (business.currency if business and business.currency else 'PKR')
    amount = max(100.0, float(data.get('amount') or (business.monthly_budget if business else 5000) or 5000))
    campaign_id = data.get('campaign_id')
    if campaign_id:
        try:
            campaign_id = int(campaign_id)
        except (TypeError, ValueError):
            campaign_id = None

    commission_pct = float(os.environ.get('VITE_PLATFORM_COMMISSION_PERCENT', '10') or 10)
    platform_fee = round(amount * (commission_pct / 100.0), 2)
    total = round(amount + platform_fee, 2)

    tracker = sanitize(data.get('tracker', ''), 100)
    payment = Payment.query.filter_by(user_id=uid, transaction_ref=tracker).first() if tracker else None

    if not payment:
        order_id = f"ADM-{uid}-{secrets.token_hex(3).upper()}"
        sp = create_safepay_checkout(total, currency, order_id=order_id)
        tx_ref = sp.get('tracker') if sp.get('success') else f"SP-SBX-{secrets.token_hex(4).upper()}"
        payment = Payment(
            user_id=uid,
            campaign_id=campaign_id,
            ad_budget=amount,
            platform_fee=platform_fee,
            total_amount=total,
            currency=currency,
            gateway='safepay_sandbox',
            transaction_ref=tx_ref,
            status='paid',
        )
        db.session.add(payment)
    else:
        payment.status = 'paid'
        tx_ref = payment.transaction_ref

    if payment.campaign_id:
        camp = Campaign.query.filter_by(id=payment.campaign_id, user_id=uid).first()
        if camp:
            camp.budget = amount
            camp.platform_fee = platform_fee
            camp.payment_status = 'paid'
            camp.status = 'active'
            if camp.impressions == 0 and META_API_MODE == 'demo':
                camp.impressions = random.randint(1800, 7500)
                camp.clicks = random.randint(45, 240)
                camp.spend = round(amount * 0.12, 2)
                camp.conversions = random.randint(3, 18)
            for ad in Advertisement.query.filter_by(campaign_id=camp.id, user_id=uid).all():
                ad.status = 'active'

    db.session.commit()
    log_activity(uid, 'safepay_payment_confirmed', f'Sandbox payment confirmed: {currency} {total:,.0f} ({tx_ref})', payment.campaign_id)
    return jsonify({
        'success': True,
        'transaction_ref': tx_ref,
        'ad_budget': amount,
        'platform_fee': platform_fee,
        'total_amount': total,
        'currency': currency,
        'redirect': url_for('dashboard_index'),
    })


# ─── Creative Library ─────────────────────────────────────────────────────────
@app.route('/dashboard/creatives')
@login_required
def dashboard_creatives():
    uid = session['user_id']
    assets = MediaAsset.query.filter_by(user_id=uid).order_by(MediaAsset.id.desc()).all()
    campaigns = Campaign.query.filter_by(user_id=uid).order_by(Campaign.id.desc()).all()
    return render_template(
        'dashboard/creatives.html',
        page_title='Creative Library',
        active_nav='creatives',
        assets=assets,
        campaigns=campaigns,
    )


@app.route('/api/creative/upload', methods=['POST'])
@login_required
def api_creative_upload():
    uid = session['user_id']
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403

    business = Business.query.filter_by(user_id=uid).order_by(Business.id.desc()).first()
    if not business:
        return jsonify({'error': 'Please create your Business Profile first.'}), 400

    campaign_id = request.form.get('campaign_id') or None
    if campaign_id:
        campaign_id = int(campaign_id)

    uploaded_files = request.files.getlist('files')
    if not uploaded_files:
        return jsonify({'error': 'Please select at least one file.'}), 400

    video_exts = {'mp4', 'mov', 'webm'}
    saved = []
    skipped = []
    for f in uploaded_files[:10]:
        if not f or not f.filename:
            continue
        if not allowed_file(f.filename):
            skipped.append(f.filename)
            continue
        ext = f.filename.rsplit('.', 1)[1].lower()
        media_type = 'video' if ext in video_exts else 'image'
        safe_name = f"creative_{uid}_{secrets.token_hex(6)}.{ext}"
        save_path = os.path.join(app.config['UPLOAD_FOLDER'], safe_name)
        f.save(save_path)
        size_b = os.path.getsize(save_path)

        asset = MediaAsset(
            user_id=uid,
            campaign_id=campaign_id,
            filename=safe_name,
            original_name=sanitize(f.filename, 200),
            file_type=media_type,
            file_size=size_b,
        )
        db.session.add(asset)
        db.session.flush()

        # AI creative analysis
        biz_ctx = (
            f"Business: {business.business_name} | "
            f"Products: {business.products_services or 'General'} | "
            f"Audience: {business.target_audience or 'General'} | "
            f"Goals: {business.marketing_goals or 'Sales'}"
        )
        lang = sanitize(request.form.get('language', 'en'), 10).lower()
        lang_rule = "Respond in Roman Urdu." if lang == 'ur' else "Respond in English."
        prompt = (
            f"{biz_ctx}\n\nCreative: [{media_type.upper()}] {f.filename}\n\n"
            "Provide EXACTLY in this format:\n"
            "HEADLINE: [single compelling headline, max 40 chars]\n"
            "PRIMARY_TEXT: [compelling ad copy, 2 sentences]\n"
            "DESCRIPTION: [short description, 1 sentence]\n"
            "CTA: [one of: Shop Now / Learn More / Send Message / Sign Up / Watch More]\n"
            "PLACEMENT: [best Meta placement: Reels / Stories / Feed / All]\n"
            "QUALITY: [one sentence of creative quality feedback and improvement tip]\n"
        )
        ai_res = call_groq_messages([
            {'role': 'system', 'content': f"You are a Meta Ads creative expert. {lang_rule}"},
            {'role': 'user', 'content': prompt},
        ], temperature=0.65, max_tokens=350)

        if ai_res['success']:
            raw = ai_res['content']
            def extract(key, text):
                for line in text.splitlines():
                    if line.startswith(key + ':'):
                        return line[len(key)+1:].strip()
                return ''
            asset.ai_headline = extract('HEADLINE', raw)[:255]
            asset.ai_primary_text = extract('PRIMARY_TEXT', raw)
            asset.ai_description = extract('DESCRIPTION', raw)
            asset.ai_cta = extract('CTA', raw)[:100]
            asset.ai_placement = extract('PLACEMENT', raw)[:100]
            asset.ai_quality_feedback = extract('QUALITY', raw)

        saved.append({
            'id': asset.id,
            'filename': safe_name,
            'original_name': sanitize(f.filename, 200),
            'type': media_type,
            'size_kb': round(size_b / 1024, 1),
            'url': url_for('static', filename=f'uploads/{safe_name}') if not IS_VERCEL else '',
            'ai_headline': asset.ai_headline or '',
            'ai_primary_text': asset.ai_primary_text or '',
            'ai_description': asset.ai_description or '',
            'ai_cta': asset.ai_cta or 'Learn More',
            'ai_placement': asset.ai_placement or 'Feed',
            'ai_quality_feedback': asset.ai_quality_feedback or '',
        })

    db.session.commit()
    log_activity(uid, 'creative_uploaded', f'Uploaded {len(saved)} creative(s)')
    return jsonify({'success': True, 'files': saved, 'skipped': skipped})


@app.route('/api/creative/delete', methods=['POST'])
@login_required
def api_creative_delete():
    uid = session['user_id']
    if not verify_csrf_soft():
        return jsonify({'error': 'Invalid CSRF token.'}), 403
    data = request.get_json(silent=True) or {}
    asset_id = data.get('id')
    if asset_id:
        asset = MediaAsset.query.filter_by(id=asset_id, user_id=uid).first()
        if asset:
            try:
                os.remove(os.path.join(app.config['UPLOAD_FOLDER'], asset.filename))
            except Exception:
                pass
            db.session.delete(asset)
            db.session.commit()
    return jsonify({'success': True})


# ─── AI Warnings & Recommendations ────────────────────────────────────────────
@app.route('/dashboard/warnings')
@login_required
def dashboard_warnings():
    uid = session['user_id']
    # Pull all campaigns + their ads
    campaigns = Campaign.query.filter_by(user_id=uid).order_by(Campaign.id.desc()).all()
    ads = Advertisement.query.filter_by(user_id=uid).order_by(Advertisement.id.desc()).all()
    ads_by_camp = {}
    for ad in ads:
        ads_by_camp.setdefault(ad.campaign_id, []).append(ad)

    warnings = []
    suggestions = []

    for c in campaigns:
        impr = int(c.impressions or 0)
        clicks = int(c.clicks or 0)
        spend = float(c.spend or 0)
        budget = float(c.budget or 0)
        ctr = round((clicks / impr) * 100, 2) if impr > 0 else 0
        camp_name = c.name

        # Campaign-level warnings
        if c.status == 'draft':
            warnings.append({'title': 'Ad Not Launched', 'description': f'"{camp_name}" is still in Draft. It is not delivering any impressions or clicks.', 'campaign': camp_name, 'severity': 'information', 'solution': 'Activate the campaign to start running ads.'})
        elif c.status == 'paused':
            warnings.append({'title': 'Campaign Paused', 'description': f'"{camp_name}" is paused — no impressions or clicks.', 'campaign': camp_name, 'severity': 'warning', 'solution': 'Resume the campaign or review why it was paused.'})
        elif impr == 0 and c.status == 'active':
            warnings.append({'title': 'Zero Views — Not Delivering', 'description': f'"{camp_name}" is active but has 0 impressions. Meta may not be delivering it.', 'campaign': camp_name, 'severity': 'critical', 'solution': 'Check audience size, budget, and ad creative. Try broadening targeting.'})
        elif budget > 0 and spend >= budget * 0.9:
            warnings.append({'title': 'Budget Nearly Exhausted', 'description': f'"{camp_name}" has spent {round(spend/budget*100)}% of its budget.', 'campaign': camp_name, 'severity': 'warning', 'solution': 'Increase budget or pause to prevent abrupt stop.'})

        if impr > 500 and ctr < 1.0:
            warnings.append({'title': 'Low CTR', 'description': f'"{camp_name}" has a CTR of only {ctr}% — below the 1% healthy threshold.', 'campaign': camp_name, 'severity': 'warning', 'solution': 'Test a new creative, improve the headline, or narrow the audience.'})

        # AI Suggestions
        if not c.media_url:
            suggestions.append({'title': 'Upload a Creative', 'description': f'"{camp_name}" has no photo or video. Ads with visuals get up to 3x more views.', 'campaign': camp_name, 'action': 'Go to Creative Library and upload images or videos.'})
        elif ctr < 1.5 and impr > 100:
            suggestions.append({'title': 'Improve Ad Creative', 'description': f'CTR is low ({ctr}%). Try a new video with a strong 3-second hook or a brighter product photo.', 'campaign': camp_name, 'action': 'Upload a new creative and A/B test it.'})
        elif c.status in ('draft', 'paused'):
            suggestions.append({'title': 'Activate Campaign', 'description': f'"{camp_name}" is not running. Launch it with a clear CTA to start getting results.', 'campaign': camp_name, 'action': 'Go to Campaigns and change status to Active.'})
        else:
            suggestions.append({'title': 'Scale Winning Ad', 'description': f'"{camp_name}" is performing. Consider duplicating to a broader lookalike audience.', 'campaign': camp_name, 'action': 'Duplicate the ad set with a 2% lookalike audience.'})

    # Existing DB recommendations
    db_recs = AiRecommendation.query.filter_by(user_id=uid, status='pending').order_by(AiRecommendation.id.desc()).limit(10).all()

    return render_template(
        'dashboard/warnings.html',
        page_title='AI Warnings & Recommendations',
        active_nav='warnings',
        warnings=warnings,
        suggestions=suggestions,
        db_recs=db_recs,
        campaign_count=len(campaigns),
    )


# ─── Settings ─────────────────────────────────────────────────────────────────
@app.route('/dashboard/settings', methods=['GET', 'POST'])
@login_required
def dashboard_settings():
    uid = session['user_id']
    user = db.session.get(User, uid)

    if request.method == 'POST':
        if not verify_csrf_soft():
            flash('Security token mismatch.', 'danger')
            return redirect(url_for('dashboard_settings'))

        action = request.form.get('action', '')

        if action == 'update_profile':
            full_name = sanitize(request.form.get('full_name', ''), 100)
            if not full_name:
                flash('Full name is required.', 'danger')
            else:
                user.full_name = full_name
                session['user_name'] = full_name
                db.session.commit()
                log_activity(uid, 'profile_updated', 'User updated their profile')
                flash('Profile updated successfully!', 'success')

        elif action == 'change_password':
            current_pass = request.form.get('current_password', '')
            new_pass = request.form.get('new_password', '')
            confirm = request.form.get('confirm_password', '')

            if not verify_password(user.password_hash, current_pass):
                flash('Current password is incorrect.', 'danger')
            elif len(new_pass) < PASSWORD_MIN_LEN:
                flash(f'New password must be at least {PASSWORD_MIN_LEN} characters.', 'danger')
            elif new_pass != confirm:
                flash('New passwords do not match.', 'danger')
            else:
                user.password_hash = hash_password(new_pass)
                db.session.commit()
                log_activity(uid, 'password_changed', 'User changed their password')
                flash('Password changed successfully!', 'success')

        return redirect(url_for('dashboard_settings'))

    return render_template(
        'dashboard/settings.html',
        page_title='Account Settings',
        active_nav='settings',
    )


if __name__ == '__main__':
    port = int(os.environ.get('PORT', 5000))
    app.run(host='0.0.0.0', port=port, debug=True)
