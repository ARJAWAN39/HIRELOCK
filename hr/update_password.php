<?php
session_start();
require '../db_connect.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$userId = $_SESSION['user_id'];

$current = $_POST['current_password'] ?? '';
$new     = $_POST['new_password'] ?? '';
$confirm = $_POST['confirm_password'] ?? '';

if ($new !== $confirm) {
    header("Location: account_settings.php?error=Passwords do not match");
    exit;
}

// Fetch existing hash
$stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();

if (!password_verify($current, $user['password'])) {
    header("Location: account_settings.php?error=Current password incorrect");
    exit;
}

// Hash new password (Argon2id)
$newHash = password_hash($new, PASSWORD_ARGON2ID);

// Update
$upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
$upd->bind_param("si", $newHash, $userId);
$upd->execute();

header("Location: account_settings.php?success=1");
exit;
