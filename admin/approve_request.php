<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

require '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Check admin authentication
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Helper function for single value queries
function scalar($conn, $sql, $types = null, $params = []) {
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_row();
    $stmt->close();
    return $row ? $row[0] : 0;
}

// Fetch pending company request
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

if ($req['status'] === 'approved') {
    header("Location: admin_dashboard.php?info=already_approved");
    exit;
}

if (empty($req['email_verified_at'])) {
    header("Location: view_request.php?id=" . $id . "&error=email_not_verified");
    exit;
}

// Generate password
$rawPass = substr(str_shuffle("ABCDEFGHJKLMNPQRSTUVWXYZ23456789abcdefghjkmnpqrstuvwxyz0123456789"), 0, 10);
$hashed  = password_hash($rawPass, PASSWORD_ARGON2ID);

$name  = $req['first_name'] . ' ' . $req['last_name'];
$email = $req['company_email'];

// Check if email exists in users table
$check = $conn->prepare("SELECT id FROM users WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    // Mark request as approved
    $update = $conn->prepare("UPDATE companies SET status='approved', updated_at = NOW(), updated_by = ? WHERE id = ?");
    $update->bind_param("ii", $_SESSION['user_id'], $id);
    $update->execute();
    $update->close();
    $check->close();
    header("Location: admin_dashboard.php?approved=exists");
    exit;
}
$check->close();

// Start transaction
$conn->begin_transaction();

try {
    $companyId = (int) $req['id'];

    // Insert HR user
    $ins = $conn->prepare("
        INSERT INTO users
        (name, email, password, role, company_id, created_at)
        VALUES (?, ?, ?, 'hr', ?, NOW())
    ");
    
    $ins->bind_param("sssi", $name, $email, $hashed, $companyId);
    $ins->execute();
    $userId = $conn->insert_id;
    $ins->close();

    // Update company request status and track admin who approved it
    $update = $conn->prepare("
        UPDATE companies
        SET status='approved', updated_at=NOW(), updated_by=?
        WHERE id=?
    ");
    $update->bind_param("ii", $_SESSION['user_id'], $id);
    $update->execute();
    $update->close();

    // Commit transaction
    $conn->commit();

    /* ==========================================
        SEND PREMIUM EMAIL USING HIRELOCK STYLE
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

        // Email content with HIRELOCK premium style
        $mail->setFrom(SMTP_USER, 'HIRELOCK System');
        $mail->addAddress($email, $name);
        
        // Optional CC to admin
        $mail->addCC(SMTP_USER, 'HIRELOCK Admin');

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';

        $mail->Subject = "🎉 Your HIRELOCK Access Has Been Approved!";

        // Premium HIRELOCK-styled email template
        $mail->Body = "
            <!DOCTYPE html>
            <html>
            <head>
            <meta charset='UTF-8'>
            <title>HIRELOCK Access Approved</title>
            </head>

            <body style='margin:0;padding:0;background:#f1f5f9;'>

            <table width='100%' cellpadding='0' cellspacing='0' style='background:#f1f5f9;padding:30px 0;'>
            <tr>
            <td align='center'>

            <!-- MAIN CONTAINER -->
            <table width='600' cellpadding='0' cellspacing='0' style='background:#ffffff;border-radius:16px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;'>

            <!-- HEADER -->
            <tr>
            <td style='background:#2563eb;padding:30px;text-align:center;'>
            <div style='font-size:28px;font-weight:800;color:#ffffff;letter-spacing:1px;'>
                HIRE<span style='color:#dbeafe;'>LOCK</span>
            </div>
            <div style='font-size:15px;color:#e0e7ff;margin-top:8px;'>
                Your Company Access Has Been Approved
            </div>
            </td>
            </tr>

            <!-- CONTENT -->
            <tr>
            <td style='padding:30px;'>

            <h2 style='margin:0 0 12px;font-size:22px;color:#0f172a;text-align:center;'>
            Congratulations, " . htmlspecialchars($name) . " 🎉
            </h2>

            <p style='margin:0 0 25px;color:#475569;font-size:15px;line-height:1.6;text-align:center;'>
            We’re excited to welcome <strong>" . htmlspecialchars($req['company_name']) . "</strong> to the HIRELOCK platform.
            Your request has been approved and your account is now active.
            </p>

            <!-- CREDENTIALS -->
            <table width='100%' cellpadding='0' cellspacing='0' style='background:#f8fafc;border-radius:12px;padding:20px;margin-bottom:25px;'>
            <tr>
            <td style='font-size:16px;font-weight:bold;color:#0f172a;padding-bottom:10px;'>
            🔐 Your Login Credentials
            </td>
            </tr>

            <tr>
            <td style='padding:8px 0;font-size:14px;color:#334155;'>
            <strong>Company:</strong> " . htmlspecialchars($req['company_name']) . "
            </td>
            </tr>

            <tr>
            <td style='padding:8px 0;font-size:14px;color:#334155;'>
            <strong>Email:</strong> " . htmlspecialchars($email) . "
            </td>
            </tr>

            <tr>
            <td style='padding:8px 0;font-size:14px;color:#334155;'>
            <strong>Temporary Password:</strong>
            <span style='font-family:monospace;background:#e0f2fe;padding:4px 8px;border-radius:6px;'>
            $rawPass
            </span>
            </td>
            </tr>
            </table>

                <!-- WARNING -->
                <table width='100%' cellpadding='0' cellspacing='0' style='margin-bottom:25px;'>
                <tr>
                    <td style='background:#fef3c7;border-left:4px solid #f59e0b;border-radius:10px;padding:15px;'>
                    <div style='font-size:13px;color:#92400e;line-height:1.6;'>

                    ⚠ <strong>Security Reminder</strong><br>
                    For security reasons, please change your password immediately after your first login.

                    <br><br>

                    ⚠ <strong>Job Board Setup Required</strong><br>
                    To publish jobs externally, please ensure you have:
                    <ul style='margin:8px 0 0 18px;padding:0;'>
                        <li>Created an account on <strong>Jobisite</strong> and <strong>PostJobFree</strong></li>
                        <li>Entered your job board credentials in <strong>Settings → Job Board Credentials</strong></li>
                    </ul>

                    <span style='display:inline-block;margin-top:6px;'>
                        Jobs cannot be auto-published until this setup is completed.
                    </span>
                    </div>
                    </td>
                </tr>
                </table>


            <!-- BUTTON -->
            <table width='100%' cellpadding='0' cellspacing='0'>
            <tr>
            <td align='center'>
            <a href='" . rtrim(BASE_URL, '/') . "/login.php'
            style='display:inline-block;background:#2563eb;color:#ffffff;
            padding:14px 28px;border-radius:10px;
            text-decoration:none;font-size:15px;font-weight:bold;'>
            Access HIRELOCK Dashboard →
            </a>
            </td>
            </tr>
            </table>

            </td>
            </tr>

            <!-- FOOTER -->
            <tr>
            <td style='background:#f8fafc;padding:20px;text-align:center;font-size:12px;color:#64748b;'>
            © " . date('Y') . " HIRELOCK. All rights reserved.<br>
            This email was sent to " . htmlspecialchars($email) . "
            </td>
            </tr>

            </table>
            <!-- END CONTAINER -->

            </td>
            </tr>
            </table>

            </body>
            </html>
            ";


        // Plain text fallback
        $mail->AltBody = "Welcome to HIRELOCK!

Congratulations, " . $name . "!

Your company " . $req['company_name'] . " has been approved for HIRELOCK access.

Login Details:
Email: " . $email . "
Temporary Password: " . $rawPass . "

Login here: " . rtrim(BASE_URL, '/') . "/login.php

Please change your password after logging in.

Best regards,
HIRELOCK Admin Team";

        $mail->send();

        hirelock_log_report(
            $conn,
            $companyId,
            $_SESSION['user_id'],
            'email_log',
            'Approval email sent',
            ['to_email' => $email, 'subject' => $mail->Subject],
            'sent',
            'company',
            $companyId
        );

        // Show success page
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Request Approved | HIRELOCK</title>
            <script src="https://cdn.tailwindcss.com"></script>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
            <style>
                :root {
                    --primary-blue: #2563eb;
                    --gradient-primary: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
                }
                
                body {
                    font-family: 'Inter', -apple-system, sans-serif;
                    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                }
                
                .success-container {
                    max-width: 600px;
                    width: 100%;
                    text-align: center;
                }
                
                .success-card {
                    background: white;
                    border-radius: 24px;
                    padding: 60px 40px;
                    box-shadow: 0 20px 60px rgba(31, 38, 135, 0.1);
                    position: relative;
                    overflow: hidden;
                }
                
                .success-card::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 6px;
                    background: var(--gradient-primary);
                }
                
                .checkmark-circle {
                    width: 100px;
                    height: 100px;
                    background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    margin: 0 auto 30px;
                    animation: scaleIn 0.5s ease-out;
                }
                
                @keyframes scaleIn {
                    from { transform: scale(0); }
                    to { transform: scale(1); }
                }
                
                .checkmark {
                    color: white;
                    font-size: 48px;
                }
                
                .success-title {
                    font-size: 36px;
                    font-weight: 800;
                    color: #0f172a;
                    margin-bottom: 15px;
                }
                
                .success-subtitle {
                    font-size: 18px;
                    color: #475569;
                    margin-bottom: 30px;
                }
                
                .info-grid {
                    display: grid;
                    grid-template-columns: 1fr;
                    gap: 15px;
                    margin: 30px 0;
                }
                
                .info-item {
                    background: #f8fafc;
                    padding: 20px;
                    border-radius: 12px;
                    text-align: left;
                }
                
                .info-label {
                    font-size: 12px;
                    color: #64748b;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                    margin-bottom: 5px;
                }
                
                .info-value {
                    font-size: 16px;
                    font-weight: 600;
                    color: #0f172a;
                }
                
                .action-buttons {
                    display: flex;
                    gap: 15px;
                    margin-top: 40px;
                    justify-content: center;
                }
                
                .btn {
                    padding: 15px 30px;
                    border-radius: 12px;
                    font-weight: 600;
                    text-decoration: none;
                    display: inline-flex;
                    align-items: center;
                    gap: 10px;
                    transition: all 0.3s ease;
                }
                
                .btn-primary {
                    background: var(--gradient-primary);
                    color: white;
                }
                
                .btn-primary:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 10px 25px rgba(37, 99, 235, 0.3);
                }
                
                .btn-secondary {
                    background: white;
                    color: #475569;
                    border: 2px solid #e2e8f0;
                }
                
                .btn-secondary:hover {
                    border-color: #cbd5e1;
                    background: #f8fafc;
                }
            </style>
        </head>
        <body>
            <div class="success-container">
                <div class="success-card">
                    <div class="checkmark-circle">
                        <i class="fas fa-check checkmark"></i>
                    </div>
                    
                    <h1 class="success-title">Request Approved Successfully! 🎉</h1>
                    <p class="success-subtitle">
                        Company access has been granted and notification email sent to<br>
                        <strong><?= htmlspecialchars($name) ?></strong> at <?= htmlspecialchars($email) ?>
                    </p>
                    
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label">Company</div>
                            <div class="info-value"><?= htmlspecialchars($req['company_name']) ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">HR Account Created</div>
                            <div class="info-value"><?= htmlspecialchars($name) ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Company ID</div>
                            <div class="info-value">#<?= $companyId ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Approved By</div>
                            <div class="info-value"><?= htmlspecialchars($_SESSION['name']) ?></div>
                        </div>
                    </div>
                    
                    <div class="action-buttons">
                        <a href="admin_dashboard.php?approved=1" class="btn btn-primary">
                            <i class="fas fa-home"></i> Back to Dashboard
                        </a>
                        <a href="view_request.php?id=<?= $id ?>" class="btn btn-secondary">
                            <i class="fas fa-eye"></i> View Request
                        </a>
                        <a href="admin_access_requests.php" class="btn btn-secondary">
                            <i class="fas fa-inbox"></i> All Requests
                        </a>
                    </div>
                </div>
            </div>
            
            <script>
                // Auto-redirect after 5 seconds
                setTimeout(() => {
                    window.location.href = 'admin_dashboard.php?approved=1';
                }, 5000);
            </script>
        </body>
        </html>
        <?php
        exit;

    } catch (Exception $e) {
        // Log email error but don't fail the approval
        error_log("Email Error: " . $mail->ErrorInfo);
        
        // Continue to show success page even if email fails
        header("Location: admin_dashboard.php?approved=1&email_error=1");
        exit;
    }

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    error_log("Approval Error: " . $e->getMessage());
    header("Location: admin_dashboard.php?error=create_fail");
    exit;
}

$conn->close();
?>
