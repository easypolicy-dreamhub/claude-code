-- Role Play Tracker tables. Safe to run more than once (IF NOT EXISTS). Nothing existing is changed.
-- Same style as mockexam_schema.sql: InnoDB, utf8mb4, every time stored in UTC.
CREATE TABLE IF NOT EXISTS rp_topics (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(80)  NOT NULL,
  active     TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rp_topic_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rp_rubrics (
  version     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  rubric_json MEDIUMTEXT   NOT NULL,
  pass_mark   TINYINT UNSIGNED NOT NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME     NOT NULL,
  PRIMARY KEY (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rp_sessions (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agent_id       INT UNSIGNED NOT NULL,
  topic_id       INT UNSIGNED NOT NULL,
  session_date   DATE         NOT NULL,
  rubric_version INT UNSIGNED NOT NULL,
  reflection     VARCHAR(500) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_rp_sess_agent (agent_id, topic_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rp_evaluations (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id   INT UNSIGNED NOT NULL,
  evaluator_id INT UNSIGNED NULL,
  ext_name     VARCHAR(120) NULL,
  ext_phone    VARCHAR(24)  NULL,
  scores_json  TEXT         NOT NULL,
  notes_json   TEXT         NULL,
  comment_text TEXT         NULL,
  takeaway     VARCHAR(300) NULL,
  status       VARCHAR(10)  NOT NULL DEFAULT 'confirmed',
  confirmed_by INT UNSIGNED NULL,
  confirmed_at DATETIME     NULL,
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NULL,
  updated_by   INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY ix_rp_eval_sess (session_id),
  KEY ix_rp_eval_by (evaluator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rp_invites (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id    INT UNSIGNED NOT NULL,
  token_hash    CHAR(64)     NOT NULL,
  created_by    INT UNSIGNED NOT NULL,
  created_at    DATETIME     NOT NULL,
  expires_at    DATETIME     NOT NULL,
  used_at       DATETIME     NULL,
  evaluation_id INT UNSIGNED NULL,
  revoked       TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rp_token (token_hash),
  KEY ix_rp_inv_sess (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rp_hits (
  id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash CHAR(64)     NOT NULL,
  hit_at  DATETIME     NOT NULL,
  PRIMARY KEY (id),
  KEY ix_rp_hits (ip_hash, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
