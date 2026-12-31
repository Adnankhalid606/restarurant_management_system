<?php
/**
 * Shared session flash messages (error, warning, success).
 * Include after header.php; each message is shown once and then cleared.
 */
$flash_alerts = [
    ['danger', 'exclamation-triangle-fill', $_SESSION["error"] ?? $_SESSION["flash_error"] ?? ""],
    ['warning', 'exclamation-circle-fill', $_SESSION["flash_warning"] ?? ""],
    ['success', 'check-circle-fill', $_SESSION["flash_success"] ?? ""],
];
unset($_SESSION["error"], $_SESSION["flash_error"], $_SESSION["flash_warning"], $_SESSION["flash_success"]);

foreach ($flash_alerts as [$flash_variant, $flash_icon, $flash_text]) {
    if ($flash_text === "") {
        continue;
    }
?>
    <div class="alert alert-<?php echo $flash_variant; ?> d-flex align-items-center mb-4 shadow-sm" role="alert">
        <i class="bi bi-<?php echo $flash_icon; ?> fs-5 me-2 flex-shrink-0"></i>
        <div><?php echo htmlspecialchars($flash_text, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
<?php } ?>
