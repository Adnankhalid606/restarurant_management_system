<?php
/**
 * Give the app its own limited database user instead of "root".
 * Run once:  C:\xampp\php\php.exe database\create-db-user.php
 * To undo it, delete config\database.local.php. Running it again sets a new password.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('DB_USE_ADMIN', true);
require_once __DIR__ . '/../config/database.php';

$db_user = 'restaurant_app';
$db_password = bin2hex(random_bytes(16));
$local_file = __DIR__ . '/../config/database.local.php';

mysqli_query($conn, "CREATE USER IF NOT EXISTS '$db_user'@'localhost' IDENTIFIED BY '$db_password'");
mysqli_query($conn, "ALTER USER '$db_user'@'localhost' IDENTIFIED BY '$db_password'");
mysqli_query($conn, "GRANT SELECT, INSERT, UPDATE, DELETE ON `$database`.* TO '$db_user'@'localhost'");

$content = "<?php\n\$username = '$db_user';\n\$password = '$db_password';\n";
if (file_put_contents($local_file, $content) === false) {
    fwrite(STDERR, "Could not write config/database.local.php. The app keeps using the old user.\n");
    exit(1);
}
echo "Done. The app now uses the limited database user '$db_user'.\n";
