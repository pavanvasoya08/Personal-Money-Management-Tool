-- PMM schema 110 — Views (Migration order step 4). The 2 approved views (A1-14).
-- The Super Admin's (and a granted Admin's) activity and login screens read only these views, never the
-- base log tables. They return event, user (USR- reference and full name), timestamp and, for activity,
-- the safe reference — nothing else: no module, description, changes, record IDs, IP address, device,
-- user agent, profile values, amounts or filenames.
-- LEFT JOIN: rows of a permanently deleted user remain (retention, D-02) with an empty user name.

CREATE VIEW `admin_activity_view` AS
SELECT
  a.`event_type`     AS `event`,
  u.`reference`      AS `user_reference`,
  u.`full_name`      AS `user_full_name`,
  a.`created_at`     AS `created_at`,
  a.`safe_reference` AS `safe_reference`
FROM `activity_logs` a
LEFT JOIN `users` u ON u.`id` = a.`user_id`
WHERE a.`is_admin_visible` = 1;

CREATE VIEW `admin_login_view` AS
SELECT
  l.`event`      AS `event`,
  u.`reference`  AS `user_reference`,
  u.`full_name`  AS `user_full_name`,
  l.`created_at` AS `created_at`
FROM `login_histories` l
LEFT JOIN `users` u ON u.`id` = l.`user_id`;
