<?php
session_start();
require '../db_connect.php';

require __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header("Location: admin_dashboard.php?error=invalid_id");
    exit;
}

// Fetch request
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$req = $res->fetch_assoc();
$stmt->close();

if (!$req) {
    header("Location: admin_dashboard.php?error=req_not_found");
    exit;
}

// Update status → rejected
$update = $conn->prepare("UPDATE companies SET status = 'rejected', updated_at = NOW(), updated_by = ? WHERE id = ?");
$update->bind_param("ii", $_SESSION['user_id'], $id);
$update->execute();
$update->close();

// Email data
$name  = $req['first_name'] . ' ' . $req['last_name'];
$email = $req['company_email'];

/* ==========================================
   SEND REJECTION EMAIL
   ========================================== */

$mail = new PHPMailer(true);

try {
    // SMTP CONFIG
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = SMTP_AUTH;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = SMTP_SECURE;
    $mail->Port       = SMTP_PORT;

    // Email setup
    $mail->setFrom(SMTP_USER, 'HIRELOCK System');
    $mail->addAddress($email, $name);

    $mail->isHTML(true);
    $mail->Subject = "HIRELOCK Access Request Update";

    $mail->Body = "
        <div style='font-family: Arial; font-size:15px; color:#333'>
            <h2 style='color:#dc2626;'>HIRELOCK Access Request</h2>

            <p>Hi <b>$name</b>,</p>

            <p>Thank you for your interest in <b>HIRELOCK</b>.</p>

            <p>
                After careful review, we regret to inform you that your access request
                could not be approved at this time.
            </p>

            <p>
                If you require further clarification or wish to submit a new request,
                please feel free to contact our team.
            </p>

            <p style='margin-top:15px'>
                📧 <b>Contact:</b> proravin30@gmail.com
            </p>

            <br>
            <p>
                Best regards,<br>
                <b>HIRELOCK Admin Team</b>
            </p>
        </div>
    ";

    $mail->send();

} catch (Exception $e) {
    echo "<h3>Email Error:</h3>";
    echo $mail->ErrorInfo;
    exit;
}

header("Location: admin_dashboard.php?rejected=1");
exit;
