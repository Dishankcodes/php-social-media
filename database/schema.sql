-- =====================================================================
-- SocialFlow (php-social-media) - reconstructed schema
-- Import into an EMPTY database (it drops and recreates all SocialFlow tables).
-- Target: MySQL 8 / MariaDB 10.4+ (InfinityFree runs MariaDB). utf8mb4 / InnoDB.
-- InfinityFree: create the DB in the control panel (name like if0_XXXXXXX_social),
-- select it in phpMyAdmin and import this file. Do NOT add CREATE DATABASE / USE.
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS post_comments;
DROP TABLE IF EXISTS post_likes;
DROP TABLE IF EXISTS posts;
DROP TABLE IF EXISTS followers;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS user_profiles;
DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS admin_profiles;
DROP TABLE IF EXISTS admins;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- users  (register.php, login.php, google_callback.php, complete_profile.php,
--         forget.php, setting.php, profile.php, admin_user.php, admin_dashboard.php ...)
-- password: VARCHAR(255) NULL for password_hash(); NULL = Google-only account
--           (old code stored '' which allowed empty-password login).
-- status values used in code: 'active','suspended','blocked'
-- login_type values used in code: 'google' (and implicit default for register.php -> 'local')
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  first_name    VARCHAR(100) NOT NULL,
  last_name     VARCHAR(100) NOT NULL DEFAULT '',
  email         VARCHAR(191) NOT NULL,
  phone         VARCHAR(20)  NULL DEFAULT NULL,           -- stored as country code + digits, e.g. +919876543210; NULL until Google users complete profile
  password      VARCHAR(255) NULL DEFAULT NULL,           -- password_hash() output (bcrypt/argon2), never plaintext
  status        ENUM('active','suspended','blocked') NOT NULL DEFAULT 'active',
  login_type    ENUM('local','google') NOT NULL DEFAULT 'local',
  google_id     VARCHAR(64)  NULL DEFAULT NULL,           -- new: Google "sub" claim for stable linking
  email_verified TINYINT(1)  NOT NULL DEFAULT 0,          -- new: Google verified_email / future email verification
  last_login_at DATETIME     NULL DEFAULT NULL,           -- new
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_phone (phone),                      -- NULLs allowed multiple times
  UNIQUE KEY uq_users_google_id (google_id),
  KEY idx_users_status (status),
  KEY idx_users_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- user_profiles  (profile.php, messages.php)  1:1 with users
-- profile_pic: relative web path, e.g. 'uploads/profile_12.png'
-- ---------------------------------------------------------------------
CREATE TABLE user_profiles (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  bio          VARCHAR(500) NULL DEFAULT NULL,
  profile_pic  VARCHAR(255) NULL DEFAULT NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_profiles_user (user_id),
  CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- settings  (setting.php)  1:1 with users
-- privacy_mode options in UI: public/private
-- share_platform options in UI: facebook/whatsapp/twitter/linkedin (code inserts 'none' as default)
-- language options in UI: en/es/hn (code inserts 'English' as default -> reconcile to 'en')
-- auto_logout_timer: HOURS (UI offers 1,2,4,6,8,12; 0 = disabled)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id               INT UNSIGNED NOT NULL,
  notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
  privacy_mode          ENUM('public','private') NOT NULL DEFAULT 'public',
  share_platform        ENUM('facebook','whatsapp','twitter','linkedin') NOT NULL DEFAULT 'facebook',
  language              VARCHAR(10) NOT NULL DEFAULT 'en',
  auto_logout_timer     TINYINT UNSIGNED NOT NULL DEFAULT 8,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settings_user (user_id),
  CONSTRAINT fk_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- followers  (search.php follow/unfollow, profile.php counts)
-- follower_id follows following_id
-- ---------------------------------------------------------------------
CREATE TABLE followers (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  follower_id   INT UNSIGNED NOT NULL,
  following_id  INT UNSIGNED NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_followers_pair (follower_id, following_id),
  KEY idx_followers_following (following_id),
  CONSTRAINT fk_followers_follower  FOREIGN KEY (follower_id)  REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_followers_following FOREIGN KEY (following_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_followers_not_self CHECK (follower_id <> following_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- posts  (post.php, feed.php, admin_post.php, admin_dashboard.php)
-- status values: 'published','draft'
-- Media is stored inline: content || '||MEDIA||' || 'uploads/<file>' (see inc_feed_lib.php).
-- ---------------------------------------------------------------------
CREATE TABLE posts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  content     TEXT NOT NULL,
  status      ENUM('published','draft') NOT NULL DEFAULT 'published',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_posts_status_created (status, created_at),
  KEY idx_posts_user_status (user_id, status, created_at),
  CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- post_likes  (feed.php / post.php toggle_like)
-- ---------------------------------------------------------------------
CREATE TABLE post_likes (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id     INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_post_likes (post_id, user_id),
  KEY idx_post_likes_user (user_id),
  CONSTRAINT fk_post_likes_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_post_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- post_comments  (feed.php / post.php add_comment)
-- ---------------------------------------------------------------------
CREATE TABLE post_comments (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id     INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  comment     VARCHAR(1000) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_post_comments_post (post_id, created_at),
  KEY idx_post_comments_user (user_id),
  CONSTRAINT fk_post_comments_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_post_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- messages  (messages.php)
-- ---------------------------------------------------------------------
CREATE TABLE messages (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sender_id    INT UNSIGNED NOT NULL,
  receiver_id  INT UNSIGNED NOT NULL,
  message      TEXT NOT NULL,
  is_read      TINYINT(1) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_messages_pair (sender_id, receiver_id, created_at),
  KEY idx_messages_inbox (receiver_id, is_read),
  CONSTRAINT fk_messages_sender   FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- notifications  (notify.php addNotification(), notifications.php, search.php poll)
-- type values used: 'like','comment','follow' ('message' reserved for rewrite)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receiver_id  INT UNSIGNED NOT NULL,
  sender_id    INT UNSIGNED NOT NULL,
  type         ENUM('like','comment','follow','message') NOT NULL,
  post_id      INT UNSIGNED NULL DEFAULT NULL,
  message      VARCHAR(255) NOT NULL DEFAULT '',
  is_read      TINYINT(1) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_receiver (receiver_id, is_read, created_at),
  KEY idx_notifications_sender (sender_id),
  KEY idx_notifications_post (post_id),
  CONSTRAINT fk_notifications_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_sender   FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notifications_post     FOREIGN KEY (post_id)     REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- admins  (login.php admin tab, control.php, admin_setting.php, admin_profiles.php, admin_dashboard.php)
-- adminname is used as the login identifier (UI field is type=email; admin_profiles overwrites it with the profile email)
-- role values: 'superadmin','editor','viewer'
-- ---------------------------------------------------------------------
CREATE TABLE admins (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  adminname   VARCHAR(191) NOT NULL,
  password    VARCHAR(255) NOT NULL,                      -- password_hash() output
  role        ENUM('superadmin','editor','viewer') NOT NULL DEFAULT 'viewer',
  last_login_at DATETIME NULL DEFAULT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_adminname (adminname),
  KEY idx_admins_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- admin_profiles  (admin_profiles.php, admin_dashboard.php activity)  1:1 with admins
-- ---------------------------------------------------------------------
CREATE TABLE admin_profiles (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id     INT UNSIGNED NOT NULL,
  full_name    VARCHAR(150) NULL DEFAULT NULL,
  email        VARCHAR(191) NULL DEFAULT NULL,
  bio          VARCHAR(500) NULL DEFAULT NULL,
  profile_pic  VARCHAR(255) NULL DEFAULT NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_profiles_admin (admin_id),
  CONSTRAINT fk_admin_profiles_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- feedback  (feedback.php insert, review.php list/delete, admin_dashboard.php stats)
-- rating 1..5 (review.php str_repeat() crashes on values outside 0..5)
-- user_id is NEW (nullable) so logged-in submissions can be linked.
-- ---------------------------------------------------------------------
CREATE TABLE feedback (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NULL DEFAULT NULL,
  full_name   VARCHAR(150) NOT NULL,
  email       VARCHAR(191) NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  review      TEXT NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_feedback_created (created_at),
  KEY idx_feedback_rating (rating),
  CONSTRAINT fk_feedback_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_feedback_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- NEW for secure rewrite: login / OTP / form rate limiting (no cron on InfinityFree:
-- prune old rows opportunistically, e.g. DELETE ... WHERE created_at < NOW() - INTERVAL 1 DAY on 1% of requests)
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  scope       VARCHAR(32)  NOT NULL,              -- 'user_login','admin_login','otp','register','feedback'
  identifier  VARCHAR(191) NOT NULL,              -- email / adminname / ip
  ip_address  VARCHAR(45)  NOT NULL,
  success     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempts_lookup (scope, identifier, created_at),
  KEY idx_login_attempts_ip (scope, ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- contact_messages  (contact.php public contact form; read them in phpMyAdmin)
-- No user_id: the form is public. ip is kept only for abuse handling.
-- ---------------------------------------------------------------------
CREATE TABLE contact_messages (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(100) NOT NULL,
  email       VARCHAR(191) NOT NULL,
  subject     VARCHAR(150) NOT NULL,
  message     TEXT NOT NULL,
  ip          VARCHAR(45)  NOT NULL DEFAULT '',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contact_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- First superadmin: after importing, open setup_admin.php in the browser,
-- create the account, then DELETE setup_admin.php from the server.
-- ---------------------------------------------------------------------
