-- PMM schema tests — harness. Creates t_results and assertion procedures in the disposable test database.
-- Removed again by 900_teardown.sql. Never run against a database with real data.

CREATE TABLE `t_results` (
  `n`       INT AUTO_INCREMENT PRIMARY KEY,
  `area`    VARCHAR(30)  NOT NULL,
  `name`    VARCHAR(200) NOT NULL,
  `passed`  TINYINT(1)   NOT NULL,
  `detail`  VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER //

-- Record a boolean assertion.
CREATE PROCEDURE `t_assert`(IN p_area VARCHAR(30), IN p_name VARCHAR(200), IN p_ok BOOLEAN, IN p_detail VARCHAR(500))
BEGIN
  INSERT INTO `t_results` (`area`, `name`, `passed`, `detail`) VALUES (p_area, p_name, COALESCE(p_ok, 0), p_detail);
END//

-- Run a statement that must fail with the given MariaDB error number.
CREATE PROCEDURE `t_expect_error`(IN p_area VARCHAR(30), IN p_name VARCHAR(200), IN p_errno INT, IN p_sql TEXT)
BEGIN
  DECLARE v_errno INT DEFAULT 0;
  DECLARE v_msg VARCHAR(500) DEFAULT '';
  DECLARE CONTINUE HANDLER FOR SQLEXCEPTION
    GET DIAGNOSTICS CONDITION 1 v_errno = MYSQL_ERRNO, v_msg = MESSAGE_TEXT;
  SET @t_sql = p_sql;
  PREPARE t_stmt FROM @t_sql;
  EXECUTE t_stmt;
  DEALLOCATE PREPARE t_stmt;
  CALL `t_assert`(p_area, p_name, v_errno = p_errno,
    IF(v_errno = p_errno, CONCAT('rejected: ', LEFT(v_msg, 200)),
       CONCAT('expected error ', p_errno, ', got ', v_errno, ' ', LEFT(v_msg, 300))));
END//

-- Run a statement that must succeed.
CREATE PROCEDURE `t_expect_ok`(IN p_area VARCHAR(30), IN p_name VARCHAR(200), IN p_sql TEXT)
BEGIN
  DECLARE v_errno INT DEFAULT 0;
  DECLARE v_msg VARCHAR(500) DEFAULT '';
  DECLARE CONTINUE HANDLER FOR SQLEXCEPTION
    GET DIAGNOSTICS CONDITION 1 v_errno = MYSQL_ERRNO, v_msg = MESSAGE_TEXT;
  SET @t_sql = p_sql;
  PREPARE t_stmt FROM @t_sql;
  EXECUTE t_stmt;
  DEALLOCATE PREPARE t_stmt;
  CALL `t_assert`(p_area, p_name, v_errno = 0, IF(v_errno = 0, 'ok', CONCAT('error ', v_errno, ' ', LEFT(v_msg, 300))));
END//

DELIMITER ;
