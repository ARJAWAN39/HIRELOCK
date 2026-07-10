<?php
// Load .env file if it exists
if (file_exists(__DIR__ . '/.env')) {
    $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            
            // Strip quotes if present
            if (preg_match('/^"(.*)"$/', $value, $matches) || preg_match("/^'(.*)'$/", $value, $matches)) {
                $value = $matches[1];
            }
            
            if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                putenv("{$name}={$value}");
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }
}

// Database Connection
$host = getenv('DB_HOST') !== false ? getenv('DB_HOST') : "localhost";
$user = getenv('DB_USER') !== false ? getenv('DB_USER') : "root";
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : "";
$db   = getenv('DB_NAME') !== false ? getenv('DB_NAME') : "hirelock_db";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

define('BASE_URL', 'http://hirelock.arjawan/');

// AI Integration Key
$gemini_key = getenv('GEMINI_API_KEY') !== false ? getenv('GEMINI_API_KEY') : 'YOUR_GEMINI_API_KEY';
define('GEMINI_API_KEY', $gemini_key);

// SMTP Configuration
define('SMTP_HOST', getenv('SMTP_HOST') !== false ? getenv('SMTP_HOST') : 'smtp.gmail.com');
define('SMTP_AUTH', getenv('SMTP_AUTH') !== false ? (getenv('SMTP_AUTH') === 'true' || getenv('SMTP_AUTH') === '1') : true);
define('SMTP_USER', getenv('SMTP_USER') !== false ? getenv('SMTP_USER') : 'your_email@gmail.com');
define('SMTP_PASS', getenv('SMTP_PASS') !== false ? getenv('SMTP_PASS') : 'your_gmail_app_password');
define('SMTP_PORT', getenv('SMTP_PORT') !== false ? (int)getenv('SMTP_PORT') : 587);
define('SMTP_SECURE', getenv('SMTP_SECURE') !== false ? getenv('SMTP_SECURE') : 'tls');
?>
