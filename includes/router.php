<?php
$page = isset($_GET['page']) ? $_GET['page'] : 'games';


if (!in_array($page, ['games', 'events', 'join', 'ratings', 'stats'], true)) $page = 'games';


$participantPages = ['join', 'ratings'];
if (in_array($page, $participantPages, true) && !$isLogin) {
    $page = 'games';
    if ($toastMsg === "") $toastMsg = "請先登入，才能使用參加活動與評分功能。";
    $showModal = true;
} elseif (in_array($page, $participantPages, true) && $myRole !== 'participant') {
    $page = 'games';
    if ($toastMsg === "") $toastMsg = "請切換到參加者模式，才能使用報名與評分功能。";
}
?>
