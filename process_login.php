<?php
session_start();
require 'db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // Get user from DB
    $stmt = $conn->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {

        $user = $result->fetch_assoc();

        // Verify Argon2id password
        if (password_verify($password, $user['password'])) {

            // Store user session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            // REDIRECT BASED ON ROLE
            if ($user['role'] === 'admin') {
                header("Location: admin/admin_dashboard.php");
                exit;
            } elseif ($user['role'] === 'hr') {
                header("Location: hr/hr_dashboard.php");
                exit;
            } else {
                // For future roles
                header("Location: index.php?error=Unknown role");
                exit;
            }

        } else {
            header("Location: login.php?error=Incorrect password");
            exit;
        }

    } else {
        header("Location: login.php?error=Account not found");
        exit;
    }
}
?>
