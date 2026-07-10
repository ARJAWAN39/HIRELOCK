<?php
require 'db_connect.php';

$token = trim($_GET['token'] ?? '');
$message_title = 'Invalid Verification Link';
$message_body = 'This verification link is missing or invalid. Please submit a new access request if needed.';
$message_type = 'error';

if ($token !== '' && ctype_xdigit($token) && strlen($token) === 64) {
    $token_hash = hash('sha256', $token);

    $stmt = $conn->prepare("
        SELECT id, company_name, company_email, email_verified_at, email_verification_expires_at
        FROM companies
        WHERE email_verification_token_hash = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $token_hash);
    $stmt->execute();
    $result = $stmt->get_result();
    $company = $result->fetch_assoc();
    $stmt->close();

    if ($company) {
        if (!empty($company['email_verified_at'])) {
            $message_title = 'Email Already Verified';
            $message_body = 'This company email has already been verified. Your request is waiting for admin review.';
            $message_type = 'success';
        } elseif (strtotime($company['email_verification_expires_at']) < time()) {
            $message_title = 'Verification Link Expired';
            $message_body = 'This verification link has expired. Please submit a new access request or contact support.';
        } else {
            $update = $conn->prepare("
                UPDATE companies
                SET email_verified_at = NOW(),
                    email_verification_token_hash = NULL,
                    email_verification_expires_at = NULL,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $update->bind_param("i", $company['id']);

            if ($update->execute()) {
                $message_title = 'Company Email Verified';
                $message_body = 'Thank you. Your access request is now ready for admin review.';
                $message_type = 'success';
            } else {
                $message_title = 'Verification Failed';
                $message_body = 'We could not verify this email right now. Please try again later.';
            }

            $update->close();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Email Verification | HIRELOCK</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center px-4 text-slate-900">
  <main class="w-full max-w-lg bg-white border border-slate-200 rounded-2xl shadow-lg p-8 text-center">
    <?php if ($message_type === 'success'): ?>
      <div class="mx-auto mb-5 w-14 h-14 rounded-2xl bg-green-100 text-green-600 flex items-center justify-center">
        <i class="fas fa-check text-2xl"></i>
      </div>
    <?php else: ?>
      <div class="mx-auto mb-5 w-14 h-14 rounded-2xl bg-red-100 text-red-600 flex items-center justify-center">
        <i class="fas fa-exclamation text-2xl"></i>
      </div>
    <?php endif; ?>

    <h1 class="text-2xl font-bold mb-3"><?= htmlspecialchars($message_title) ?></h1>
    <p class="text-slate-600 leading-relaxed mb-6"><?= htmlspecialchars($message_body) ?></p>

    <a href="index.php" class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors">
      Back to Home
      <i class="fas fa-arrow-right text-sm"></i>
    </a>
  </main>
</body>
</html>
