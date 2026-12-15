<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/domain.php';
require __DIR__ . '/includes/email_verification.php';
require __DIR__ . '/includes/actions.php';
require __DIR__ . '/includes/router.php';

require __DIR__ . '/views/layout/top.php';
require __DIR__ . '/views/pages/' . $page . '.php';
require __DIR__ . '/views/partials/auth-modal.php';
require __DIR__ . '/views/layout/footer.php';

$conn->close();
?>