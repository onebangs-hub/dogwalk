-- 도그워크(DogWalk) 테이블 (접두사 dw_) : install.php 가 실행합니다.
CREATE TABLE IF NOT EXISTS dw_settings (
  k VARCHAR(60) NOT NULL PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(30) NOT NULL,
  pass_hash VARCHAR(255) NOT NULL,
  nickname VARCHAR(30) NOT NULL,
  email VARCHAR(120) NULL,
  phone VARCHAR(20) NULL,
  kakao_agree TINYINT(1) NOT NULL DEFAULT 0,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  device TINYINT(1) NOT NULL DEFAULT 0,
  reg_ip VARCHAR(45) NULL,
  points INT NOT NULL DEFAULT 0,
  dog_name VARCHAR(20) NULL,
  dog_model_id INT UNSIGNED NULL,
  owner_model_id INT UNSIGNED NULL,
  streak INT NOT NULL DEFAULT 0,
  last_walk_day DATE NULL,
  remind_day DATE NULL,
  created_at DATETIME NOT NULL,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_username (username), KEY ix_regip (reg_ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_remember (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY ix_token (token_hash), KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_models (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('dog','owner') NOT NULL,
  name VARCHAR(40) NOT NULL,
  description VARCHAR(200) NULL,
  file_path VARCHAR(200) NOT NULL,
  height DECIMAL(5,2) NOT NULL DEFAULT 0.40,
  rot DECIMAL(6,1) NOT NULL DEFAULT 0,
  walk_ref DECIMAL(5,2) NOT NULL DEFAULT 0.50,
  run_ref DECIMAL(5,2) NOT NULL DEFAULT 2.20,
  price INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY ix_kind (kind, is_active, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_user_models (
  user_id INT UNSIGNED NOT NULL,
  model_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, model_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_walks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  guest_id CHAR(16) NULL,
  dog_name VARCHAR(20) NOT NULL,
  time_of_day ENUM('day','sunset','night') NOT NULL DEFAULT 'day',
  distance DECIMAL(8,1) NOT NULL DEFAULT 0,
  duration INT NOT NULL DEFAULT 0,
  treats INT NOT NULL DEFAULT 0,
  fetches INT NOT NULL DEFAULT 0,
  pooped INT NOT NULL DEFAULT 0,
  cleaned INT NOT NULL DEFAULT 0,
  happiness INT NOT NULL DEFAULT 0,
  score INT NOT NULL DEFAULT 0,
  points INT NOT NULL DEFAULT 0,
  device VARCHAR(10) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_user (user_id, created_at), KEY ix_guest (guest_id), KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_point_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(20) NOT NULL,
  memo VARCHAR(200) NULL,
  amount INT NOT NULL,
  balance INT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_user (user_id, created_at), KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  order_no VARCHAR(40) NOT NULL,
  amount INT NOT NULL,
  points INT NOT NULL,
  method VARCHAR(20) NULL,
  status ENUM('ready','paid','cancelled','failed') NOT NULL DEFAULT 'ready',
  tno VARCHAR(40) NULL,
  res_cd VARCHAR(10) NULL,
  res_msg VARCHAR(200) NULL,
  created_at DATETIME NOT NULL,
  paid_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  UNIQUE KEY uq_order (order_no), KEY ix_user (user_id), KEY ix_status (status, paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_music (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(80) NOT NULL,
  artist VARCHAR(80) NULL,
  license VARCHAR(80) NULL,
  source_url VARCHAR(200) NULL,
  file_path VARCHAR(200) NOT NULL,
  size INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_kakao_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  phone VARCHAR(20) NOT NULL,
  event VARCHAR(20) NOT NULL,
  template VARCHAR(40) NULL,
  content TEXT NULL,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  result VARCHAR(250) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_created (created_at), KEY ix_user_event (user_id, event, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_push_subs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  endpoint VARCHAR(500) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  device VARCHAR(10) NULL,
  browser VARCHAR(40) NULL,
  created_at DATETIME NOT NULL,
  last_ok DATETIME NULL,
  fails INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ep (endpoint_hash), KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_push_queue (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sub_id INT UNSIGNED NOT NULL,
  title VARCHAR(80) NOT NULL,
  body VARCHAR(250) NOT NULL,
  url VARCHAR(200) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_sub (sub_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_push_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  event VARCHAR(20) NOT NULL,
  title VARCHAR(80) NOT NULL,
  body VARCHAR(250) NOT NULL,
  devices INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_online (
  vid CHAR(16) NOT NULL PRIMARY KEY,
  seen INT UNSIGNED NOT NULL,
  KEY ix_seen (seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_visits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  day DATE NOT NULL,
  hour TINYINT NOT NULL DEFAULT 0,
  vid CHAR(16) NOT NULL,
  user_id INT UNSIGNED NULL,
  path VARCHAR(40) NOT NULL,
  device VARCHAR(10) NOT NULL,
  ref_host VARCHAR(80) NULL,
  KEY ix_day (day, vid), KEY ix_user (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_languages (
  code VARCHAR(10) NOT NULL PRIMARY KEY,
  label VARCHAR(40) NOT NULL,
  name_ko VARCHAR(40) NULL,
  sort INT NOT NULL DEFAULT 0,
  visible TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 아이디·비밀번호 찾기: 요청 기록(횟수 제한)과 비밀번호 재설정 링크의 열쇠(해시만 저장, 30분, 한 번)
CREATE TABLE IF NOT EXISTS dw_find (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('id','pw') NOT NULL,
  user_id INT UNSIGNED NULL,
  email VARCHAR(120) NOT NULL,
  token_hash CHAR(64) NULL,
  expires_at DATETIME NULL,
  used_at DATETIME NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_token (token_hash), KEY ix_email (email, created_at), KEY ix_ip (ip, created_at), KEY ix_user (user_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 산책이야기: 칠판에 붙은 쪽지 (status 1 = 공개, 0 = 관리자가 숨김)
CREATE TABLE IF NOT EXISTS dw_stories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  nickname VARCHAR(30) NOT NULL,
  dog_name VARCHAR(20) NOT NULL DEFAULT '',
  body VARCHAR(600) NOT NULL,
  photo_path VARCHAR(160) NULL,
  color TINYINT NOT NULL DEFAULT 0,
  status TINYINT(1) NOT NULL DEFAULT 1,
  sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY ix_list (status, id), KEY ix_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 산책이야기: AI 심사 기록 (통과·거절 이유·토큰)
CREATE TABLE IF NOT EXISTS dw_story_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(600) NOT NULL,
  has_photo TINYINT(1) NOT NULL DEFAULT 0,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  why VARCHAR(12) NOT NULL DEFAULT '',
  detail VARCHAR(300) NOT NULL DEFAULT '',
  tok_in INT UNSIGNED NOT NULL DEFAULT 0,
  tok_out INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY ix_user (user_id, created_at), KEY ix_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 맞춤 굿즈: 상품, 디자인 스타일, 요청(주문), 대화, 올린 사진·시안
CREATE TABLE IF NOT EXISTS dw_goods_products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(40) NOT NULL,
    description VARCHAR(300) NOT NULL DEFAULT '',
    price INT NOT NULL DEFAULT 0,
    sizes VARCHAR(120) NOT NULL DEFAULT '',
    colors VARCHAR(160) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_goods_styles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(40) NOT NULL,
    description VARCHAR(200) NOT NULL DEFAULT '',
    sample_path VARCHAR(160) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_goods_orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_no VARCHAR(20) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NULL,
    product_name VARCHAR(40) NOT NULL DEFAULT '',
    style_name VARCHAR(40) NOT NULL DEFAULT '',
    size VARCHAR(20) NOT NULL DEFAULT '',
    color VARCHAR(20) NOT NULL DEFAULT '',
    qty SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    dog_name VARCHAR(20) NOT NULL DEFAULT '',
    text_on VARCHAR(40) NOT NULL DEFAULT '',
    status VARCHAR(10) NOT NULL DEFAULT 'new',
    price INT NOT NULL DEFAULT 0,
    ship_fee INT NOT NULL DEFAULT 0,
    payer VARCHAR(30) NOT NULL DEFAULT '',
    contact_name VARCHAR(30) NOT NULL DEFAULT '',
    contact_phone VARCHAR(20) NOT NULL DEFAULT '',
    zipcode VARCHAR(10) NOT NULL DEFAULT '',
    addr1 VARCHAR(200) NOT NULL DEFAULT '',
    addr2 VARCHAR(120) NOT NULL DEFAULT '',
    ship_memo VARCHAR(120) NOT NULL DEFAULT '',
    courier VARCHAR(20) NOT NULL DEFAULT '',
    tracking VARCHAR(40) NOT NULL DEFAULT '',
    admin_memo VARCHAR(500) NOT NULL DEFAULT '',
    unread_user SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    unread_admin SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_no (order_no), KEY ix_user (user_id, id), KEY ix_status (status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_goods_msgs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    sender VARCHAR(6) NOT NULL,
    body VARCHAR(1000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY ix_order (order_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS dw_goods_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    msg_id INT UNSIGNED NULL,
    kind VARCHAR(6) NOT NULL DEFAULT 'photo',
    path VARCHAR(160) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ix_order (order_id, id), KEY ix_msg (msg_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
