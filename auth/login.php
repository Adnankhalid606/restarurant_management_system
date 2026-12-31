<?php

require_once __DIR__ . "/../includes/helpers.php";
start_secure_session();

require_once "../config/database.php";
require_once "../includes/login-throttle.php";

$error = "";
if (isset($_GET["error"])) {
    if ($_GET["error"] === "deactivated") {
        $error = "Your account has been deactivated. Please contact your system administrator.";
    } elseif ($_GET["error"] === "password") {
        $error = "The password of this account was changed. Please sign in with the new password.";
    } elseif ($_GET["error"] === "expired") {
        $error = "Your session has expired due to 30 minutes of inactivity. Please sign in again.";
    }
}

if (isset($_SESSION["user_id"])) {
    header("Location: ../index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }

    $login_input = trim($_POST["login_input"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($login_input === "" || $password === "") {
        $error = "Please provide both username/email and password.";
    } elseif (login_is_blocked($conn, $login_name = mb_substr(mb_strtolower($login_input), 0, 150), $client_ip = $_SERVER["REMOTE_ADDR"] ?? "")) {
        $error = "Too many failed sign-in attempts. Please wait " . LOGIN_LOCK_MINUTES . " minutes and try again.";
    } else {
        $sql = "SELECT id, name, username, email, password, role, is_active
                FROM users
                WHERE email = ? OR username = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $login_input, $login_input);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        // Unknown accounts are checked against a dummy hash so both cases take the same time
        $password_hash = $user["password"] ?? '$2y$10$usesomesillystringforeuKDzjBd8nPbJxYQ7J0WmGz5GDMgV5Yle';
        $password_ok = password_verify($password, $password_hash);

        if (!$user || !$password_ok) {

            login_record_failure($conn, $login_name, $client_ip);
            $error = "Invalid username/email or password.";

        } elseif (!$user["is_active"]) {

            $error = "Your account is inactive.";

        } else {

            login_clear_failures($conn, $login_name, $client_ip);
            session_regenerate_id(true);
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["user_name"] = $user["name"];
            $_SESSION["username"] = $user["username"];
            $_SESSION["user_email"] = $user["email"];
            $_SESSION["role"] = $user["role"];
            $_SESSION["last_activity"] = time();
            $_SESSION["password_mark"] = password_mark($user["password"]);

            header("Location: ../index.php");
            exit;
        }
    }
};

$page_title = "Sign In";
$no_shell = true;
require_once "../includes/header.php";
?>

<div class="login-wrapper position-relative">
    <div class="position-absolute top-0 end-0 p-3 d-flex align-items-center gap-2">
        <button class="appearance-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#appearancePanel" aria-controls="appearancePanel" aria-label="Open appearance settings" title="Appearance settings">
            <i class="bi bi-gear-fill" aria-hidden="true"></i>
        </button>
        <button class="theme-toggle-btn" id="themeToggleBtn" type="button" role="switch" aria-checked="false" aria-label="Switch to dark mode" title="Switch to dark mode">
            <span class="theme-toggle-track">
                <span class="theme-toggle-thumb">
                    <i class="bi bi-sun-fill theme-icon-sun"></i>
                    <i class="bi bi-moon-stars-fill theme-icon-moon"></i>
                </span>
            </span>
        </button>
    </div>
    <div class="login-card rb-surface">
        <div class="text-center mb-4">
            <div class="login-brand-icon">
                <i class="bi bi-shop"></i>
            </div>
            <h4 class="fw-bold mb-1 rb-text-primary">RestoBar POS</h4>
            <p class="rb-text-muted small mb-0">Restaurant Management System</p>
        </div>

        <?php if ($error !== "") { ?>
            <div class="alert alert-danger d-flex align-items-center py-2 px-3 mb-3 border-danger-subtle" role="alert">
                <i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>
                <div class="small fw-medium"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        <?php } ?>

        <form method="POST" action="">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="login_input" class="form-label pos-form-label">Username or Email</label>
                <div class="input-group">
                    <span class="input-group-text rb-surface-subtle rb-text-muted border-end-0">
                        <i class="bi bi-person-badge"></i>
                    </span>
                    <input
                        type="text"
                        id="login_input"
                        name="login_input"
                        class="form-control pos-form-control border-start-0 ps-2"
                        placeholder="username or staff@restobar.com"
                        value="<?php echo isset($_POST['login_input']) ? htmlspecialchars($_POST['login_input'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                        required
                        autofocus
                    >
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label pos-form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text rb-surface-subtle rb-text-muted border-end-0">
                        <i class="bi bi-lock"></i>
                    </span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control pos-form-control border-start-0 ps-2"
                        placeholder="••••••••"
                        required
                    >
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold d-flex align-items-center justify-content-center gap-2">
                <i class="bi bi-box-arrow-in-right"></i>
                <span>Sign In</span>
            </button>
        </form>

        <div class="mt-4 pt-3 border-top text-center">
            <span class="text-muted small">
                <i class="bi bi-shield-check me-1 text-secondary"></i> Authorized Staff Access Only
            </span>
        </div>
    </div>
</div>

<?php
require_once "../includes/footer.php";
?>