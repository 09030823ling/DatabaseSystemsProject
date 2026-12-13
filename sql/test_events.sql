-- PARTY LAB sample activities for testing.
-- Import this file after selecting the application database in phpMyAdmin.
-- These rows belong to the existing organizer whose o_id is 'linlin'.
-- If your organizer uses a different o_id, replace 'linlin' throughout.
-- INSERT IGNORE makes repeated imports safe; existing rows are not overwritten.

START TRANSACTION;

INSERT IGNORE INTO `event`
    (`e_id`, `e_name`, `e_date`, `e_p_num`, `o_id`, `is_public`, `secret_key`, `target_duration_mins`, `location_type`)
VALUES
    ('TST01', '新生相見歡：校園破冰日', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 32, 'linlin', 1, NULL, 150, '室內/室外'),
    ('TST02', '好友生日桌遊派對', DATE_ADD(CURDATE(), INTERVAL 21 DAY), 8, 'linlin', 0, 'TSTPRV', 100, '室內'),
    ('TST03', '春日戶外團隊挑戰', DATE_ADD(CURDATE(), INTERVAL 30 DAY), 36, 'linlin', 1, NULL, 120, '室外'),
    ('TST04', '小組推理與交流之夜', DATE_ADD(CURDATE(), INTERVAL 40 DAY), 12, 'linlin', 0, 'PRIVAA', 90, '室內'),
    ('TST05', '親子同樂暖身派對', DATE_ADD(CURDATE(), INTERVAL 50 DAY), 18, 'linlin', 1, NULL, 75, '室內/室外');

INSERT IGNORE INTO `event_game` (`e_id`, `g_id`, `v_id`, `play_order`)
SELECT e.`e_id`, plan.`g_id`, plan.`v_id`, plan.`play_order`
FROM `event` AS e
JOIN (
    SELECT 'G01' AS `g_id`, 'V02' AS `v_id`, 1 AS `play_order`
    UNION ALL SELECT 'G09', 'V12', 2
    UNION ALL SELECT 'G20', NULL, 3
) AS plan
JOIN `game` AS g ON g.`g_id` = plan.`g_id`
LEFT JOIN `game_variant` AS v ON v.`v_id` = plan.`v_id` AND v.`g_id` = plan.`g_id`
WHERE e.`e_id` = 'TST01' AND e.`o_id` = 'linlin' AND e.`e_name` = '新生相見歡：校園破冰日'
  AND (plan.`v_id` IS NULL OR v.`v_id` IS NOT NULL)
UNION ALL
SELECT e.`e_id`, plan.`g_id`, plan.`v_id`, plan.`play_order`
FROM `event` AS e
JOIN (
    SELECT 'G04' AS `g_id`, 'V03' AS `v_id`, 1 AS `play_order`
    UNION ALL SELECT 'G07', 'V10', 2
    UNION ALL SELECT 'G11', 'V13', 3
) AS plan
JOIN `game` AS g ON g.`g_id` = plan.`g_id`
LEFT JOIN `game_variant` AS v ON v.`v_id` = plan.`v_id` AND v.`g_id` = plan.`g_id`
WHERE e.`e_id` = 'TST02' AND e.`o_id` = 'linlin' AND e.`e_name` = '好友生日桌遊派對'
  AND (plan.`v_id` IS NULL OR v.`v_id` IS NOT NULL)
UNION ALL
SELECT e.`e_id`, plan.`g_id`, plan.`v_id`, plan.`play_order`
FROM `event` AS e
JOIN (
    SELECT 'G06' AS `g_id`, 'V09' AS `v_id`, 1 AS `play_order`
    UNION ALL SELECT 'G19', 'V18', 2
    UNION ALL SELECT 'G20', NULL, 3
) AS plan
JOIN `game` AS g ON g.`g_id` = plan.`g_id`
LEFT JOIN `game_variant` AS v ON v.`v_id` = plan.`v_id` AND v.`g_id` = plan.`g_id`
WHERE e.`e_id` = 'TST03' AND e.`o_id` = 'linlin' AND e.`e_name` = '春日戶外團隊挑戰'
  AND (plan.`v_id` IS NULL OR v.`v_id` IS NOT NULL)
UNION ALL
SELECT e.`e_id`, plan.`g_id`, plan.`v_id`, plan.`play_order`
FROM `event` AS e
JOIN (
    SELECT 'G04' AS `g_id`, 'V03' AS `v_id`, 1 AS `play_order`
    UNION ALL SELECT 'G11', 'V13', 2
    UNION ALL SELECT 'G07', 'V10', 3
) AS plan
JOIN `game` AS g ON g.`g_id` = plan.`g_id`
LEFT JOIN `game_variant` AS v ON v.`v_id` = plan.`v_id` AND v.`g_id` = plan.`g_id`
WHERE e.`e_id` = 'TST04' AND e.`o_id` = 'linlin' AND e.`e_name` = '小組推理與交流之夜'
  AND (plan.`v_id` IS NULL OR v.`v_id` IS NOT NULL)
UNION ALL
SELECT e.`e_id`, plan.`g_id`, plan.`v_id`, plan.`play_order`
FROM `event` AS e
JOIN (
    SELECT 'G05' AS `g_id`, 'V08' AS `v_id`, 1 AS `play_order`
    UNION ALL SELECT 'G07', 'V10', 2
    UNION ALL SELECT 'G08', 'V11', 3
) AS plan
JOIN `game` AS g ON g.`g_id` = plan.`g_id`
LEFT JOIN `game_variant` AS v ON v.`v_id` = plan.`v_id` AND v.`g_id` = plan.`g_id`
WHERE e.`e_id` = 'TST05' AND e.`o_id` = 'linlin' AND e.`e_name` = '親子同樂暖身派對'
  AND (plan.`v_id` IS NULL OR v.`v_id` IS NOT NULL);

COMMIT;

-- Private activity access keys:
-- TST02: TSTPRV
-- TST04: PRIVAA
