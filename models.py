from datetime import datetime, timezone
from flask_sqlalchemy import SQLAlchemy

db = SQLAlchemy()


def utcnow():
    return datetime.now(timezone.utc).replace(tzinfo=None)


class User(db.Model):
    __tablename__ = 'users'
    id = db.Column(db.Integer, primary_key=True)
    full_name = db.Column(db.String(100), nullable=False)
    email = db.Column(db.String(191), nullable=False, unique=True, index=True)
    password_hash = db.Column(db.String(255), nullable=False)
    role = db.Column(db.String(20), nullable=False, default='user', index=True)
    is_active = db.Column(db.Boolean, nullable=False, default=True)
    avatar = db.Column(db.String(255), nullable=True)
    reset_token = db.Column(db.String(255), nullable=True)
    reset_expires = db.Column(db.DateTime, nullable=True)
    otp_code = db.Column(db.String(10), nullable=True)
    otp_expires = db.Column(db.DateTime, nullable=True)
    preferred_language = db.Column(db.String(10), nullable=True)  # 'en' or 'ur'
    last_login = db.Column(db.DateTime, nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)
    updated_at = db.Column(db.DateTime, nullable=False, default=utcnow, onupdate=utcnow)


class Business(db.Model):
    __tablename__ = 'businesses'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, db.ForeignKey('users.id', ondelete='CASCADE'), nullable=False, index=True)
    business_name = db.Column(db.String(200), nullable=False)
    business_category = db.Column(db.String(150), nullable=True)
    industry = db.Column(db.String(100), nullable=True)
    business_description = db.Column(db.Text, nullable=True)
    location = db.Column(db.String(200), nullable=True)
    website_url = db.Column(db.String(500), nullable=True)
    products_services = db.Column(db.Text, nullable=True)
    target_audience = db.Column(db.Text, nullable=True)
    target_country = db.Column(db.String(100), nullable=True)
    target_city = db.Column(db.String(100), nullable=True)
    business_email = db.Column(db.String(200), nullable=True)
    contact_number = db.Column(db.String(50), nullable=True)
    target_customer_type = db.Column(db.String(100), nullable=True)
    marketing_goals = db.Column(db.Text, nullable=True)
    monthly_budget = db.Column(db.Float, default=0.0)
    currency = db.Column(db.String(10), default='PKR')
    logo_path = db.Column(db.String(500), nullable=True)
    brand_icon_path = db.Column(db.String(500), nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)
    updated_at = db.Column(db.DateTime, nullable=False, default=utcnow, onupdate=utcnow)


class Campaign(db.Model):
    __tablename__ = 'campaigns'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, db.ForeignKey('users.id', ondelete='CASCADE'), nullable=False, index=True)
    business_id = db.Column(db.Integer, nullable=True)
    name = db.Column(db.String(200), nullable=False)
    objective = db.Column(db.String(100), default='awareness')
    platform = db.Column(db.String(50), default='meta', index=True)
    status = db.Column(db.String(20), nullable=False, default='draft', index=True)
    budget = db.Column(db.Float, default=0.0)
    daily_budget = db.Column(db.Float, default=0.0)
    spend = db.Column(db.Float, default=0.0)
    impressions = db.Column(db.Integer, default=0)
    reach = db.Column(db.Integer, default=0)
    clicks = db.Column(db.Integer, default=0)
    link_clicks = db.Column(db.Integer, default=0)
    conversions = db.Column(db.Integer, default=0)
    leads = db.Column(db.Integer, default=0)
    cpc = db.Column(db.Float, default=0.0)
    cpm = db.Column(db.Float, default=0.0)
    duration_days = db.Column(db.Integer, default=7)
    target_age_min = db.Column(db.Integer, default=18)
    target_age_max = db.Column(db.Integer, default=65)
    target_locations = db.Column(db.Text, nullable=True)
    audience_interests = db.Column(db.Text, nullable=True)
    ai_strategy = db.Column(db.Text, nullable=True)
    start_date = db.Column(db.Date, nullable=True)
    end_date = db.Column(db.Date, nullable=True)
    notes = db.Column(db.Text, nullable=True)
    media_url = db.Column(db.Text, nullable=True)
    platform_fee = db.Column(db.Float, default=0.0)
    payment_status = db.Column(db.String(20), default='unpaid')
    is_demo = db.Column(db.Boolean, default=True)
    meta_campaign_id = db.Column(db.String(100), nullable=True)
    last_synced = db.Column(db.DateTime, nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)
    updated_at = db.Column(db.DateTime, nullable=False, default=utcnow, onupdate=utcnow)


class AdSet(db.Model):
    __tablename__ = 'ad_sets'
    id = db.Column(db.Integer, primary_key=True)
    campaign_id = db.Column(db.Integer, db.ForeignKey('campaigns.id', ondelete='CASCADE'), nullable=False, index=True)
    name = db.Column(db.String(200), nullable=False)
    audience = db.Column(db.Text, nullable=True)
    placement = db.Column(db.String(200), nullable=True)
    age_min = db.Column(db.Integer, default=18)
    age_max = db.Column(db.Integer, default=65)
    gender = db.Column(db.String(10), default='all')
    daily_budget = db.Column(db.Float, default=0.0)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class Advertisement(db.Model):
    __tablename__ = 'advertisements'
    id = db.Column(db.Integer, primary_key=True)
    ad_set_id = db.Column(db.Integer, nullable=True)
    campaign_id = db.Column(db.Integer, nullable=True, index=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    name = db.Column(db.String(255), nullable=True)
    headline = db.Column(db.String(255), nullable=True)
    primary_text = db.Column(db.Text, nullable=True)
    description = db.Column(db.Text, nullable=True)
    cta = db.Column(db.String(100), default='Learn More')
    media_url = db.Column(db.String(500), nullable=True)
    ad_type = db.Column(db.String(20), default='image')
    status = db.Column(db.String(20), default='draft')
    impressions = db.Column(db.Integer, default=0)
    reach = db.Column(db.Integer, default=0)
    clicks = db.Column(db.Integer, default=0)
    link_clicks = db.Column(db.Integer, default=0)
    ctr = db.Column(db.Float, default=0.0)
    cpc = db.Column(db.Float, default=0.0)
    cpm = db.Column(db.Float, default=0.0)
    leads = db.Column(db.Integer, default=0)
    conversions = db.Column(db.Integer, default=0)
    spend = db.Column(db.Float, default=0.0)
    meta_ad_id = db.Column(db.String(100), nullable=True)
    last_synced = db.Column(db.DateTime, nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class Keyword(db.Model):
    __tablename__ = 'keywords'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    business_id = db.Column(db.Integer, nullable=True)
    keyword = db.Column(db.String(255), nullable=False, index=True)
    type = db.Column(db.String(20), default='broad')
    category = db.Column(db.String(100), nullable=True)
    est_cpc = db.Column(db.Float, nullable=True)
    est_volume = db.Column(db.String(50), nullable=True)
    is_saved = db.Column(db.Boolean, default=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class AiRecommendation(db.Model):
    __tablename__ = 'ai_recommendations'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    campaign_id = db.Column(db.Integer, nullable=True, index=True)
    ad_id = db.Column(db.Integer, nullable=True)
    type = db.Column(db.String(100), default='optimization')
    title = db.Column(db.String(255), nullable=True)
    description = db.Column(db.Text, nullable=True)
    recommendation = db.Column(db.Text, nullable=True)
    severity = db.Column(db.String(20), default='information')  # critical, warning, information
    status = db.Column(db.String(20), default='pending', index=True)
    approved_at = db.Column(db.DateTime, nullable=True)
    executed_at = db.Column(db.DateTime, nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class ActivityLog(db.Model):
    __tablename__ = 'activity_logs'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=True, index=True)
    campaign_id = db.Column(db.Integer, nullable=True)
    action = db.Column(db.String(100), nullable=False, index=True)
    details = db.Column(db.Text, nullable=True)
    ip_address = db.Column(db.String(45), nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow, index=True)


class ApiConnection(db.Model):
    __tablename__ = 'api_connections'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False)
    platform = db.Column(db.String(50), nullable=False)
    access_token = db.Column(db.Text, nullable=True)
    token_expiry = db.Column(db.DateTime, nullable=True)
    account_id = db.Column(db.String(100), nullable=True)
    status = db.Column(db.String(20), default='demo')
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)
    updated_at = db.Column(db.DateTime, nullable=False, default=utcnow, onupdate=utcnow)

    __table_args__ = (
        db.UniqueConstraint('user_id', 'platform', name='uniq_user_platform'),
    )


class AiStrategy(db.Model):
    __tablename__ = 'ai_strategies'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    business_id = db.Column(db.Integer, nullable=True)
    strategy = db.Column(db.Text, nullable=True)
    type = db.Column(db.String(20), default='marketing')
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class Payment(db.Model):
    __tablename__ = 'payments'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    campaign_id = db.Column(db.Integer, nullable=True, index=True)
    ad_budget = db.Column(db.Float, default=0.0)
    platform_fee = db.Column(db.Float, default=0.0)
    total_amount = db.Column(db.Float, default=0.0)
    currency = db.Column(db.String(10), default='PKR')
    gateway = db.Column(db.String(50), default='safepay_sandbox')
    transaction_ref = db.Column(db.String(100), nullable=True)
    status = db.Column(db.String(20), default='paid')
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)


class MediaAsset(db.Model):
    __tablename__ = 'media_assets'
    id = db.Column(db.Integer, primary_key=True)
    user_id = db.Column(db.Integer, nullable=False, index=True)
    campaign_id = db.Column(db.Integer, nullable=True, index=True)
    ad_id = db.Column(db.Integer, nullable=True, index=True)
    filename = db.Column(db.String(300), nullable=False)
    original_name = db.Column(db.String(300), nullable=True)
    file_type = db.Column(db.String(20), default='image')  # image | video | logo | icon
    file_size = db.Column(db.Integer, default=0)
    ai_headline = db.Column(db.String(255), nullable=True)
    ai_primary_text = db.Column(db.Text, nullable=True)
    ai_description = db.Column(db.Text, nullable=True)
    ai_cta = db.Column(db.String(100), nullable=True)
    ai_placement = db.Column(db.String(100), nullable=True)
    ai_quality_feedback = db.Column(db.Text, nullable=True)
    created_at = db.Column(db.DateTime, nullable=False, default=utcnow)
