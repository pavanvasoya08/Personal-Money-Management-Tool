-- PMM schema tests — remove the test harness objects (fixtures stay in the disposable database until it is dropped).
DROP FUNCTION IF EXISTS `t_id`;
DROP PROCEDURE IF EXISTS `t_expect_ok`;
DROP PROCEDURE IF EXISTS `t_expect_error`;
DROP PROCEDURE IF EXISTS `t_assert`;
DROP TABLE IF EXISTS `t_results`;
