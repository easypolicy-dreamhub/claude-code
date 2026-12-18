-- Role Play Tracker, update 1: who took an intern in. Safe to run more than once. Nothing existing is changed.
-- Interns are outside the team tree in every tool, so this link lives only inside the Role Play Tracker.
CREATE TABLE IF NOT EXISTS rp_intern_links (
  member_id    INT UNSIGNED NOT NULL,
  recruiter_id INT UNSIGNED NOT NULL,
  set_by       INT UNSIGNED NULL,
  set_at       DATETIME     NOT NULL,
  PRIMARY KEY (member_id),
  KEY ix_rp_intern_rec (recruiter_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
