<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$company_id = $_SESSION['company_id'] ?? null;
$user_id = $_SESSION['user_id'];

// Prepare POST data for bind_param (MUST be variables)
$phone        = $_POST['phone'] ?? null;
$industry     = $_POST['industry'] ?? null;
$company_size = $_POST['company_size'] ?? null;
$description  = $_POST['description'] ?? null;
$website      = $_POST['website'] ?? null;
$address1     = $_POST['address_line1'] ?? null;
$address2     = $_POST['address_line2'] ?? null;
$action = "company_update";



if (!$company_id) {
    die("Company ID not found.");
}

// Get existing company data
$stmt = $conn->prepare("
    SELECT *
    FROM companies
    WHERE id = ?
");
$stmt->bind_param("i", $company_id);
$stmt->execute();
$existing_company = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$existing_company) {
    die("Company record not found.");
}

// Handle file upload
$logo_path = $existing_company['logo'] ?? null;
if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = '../uploads/company_logos/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_extension = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
    $filename = 'company_' . $company_id . '_' . time() . '.' . $file_extension;
    $target_file = $upload_dir . $filename;
    
    // Validate image
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $file_type = mime_content_type($_FILES['logo']['tmp_name']);
    
    if (in_array($file_type, $allowed_types)) {
        if (move_uploaded_file($_FILES['logo']['tmp_name'], $target_file)) {
            $logo_path = 'uploads/company_logos/' . $filename;
            
            // Delete old logo if exists
            if ($existing_company['logo'] && file_exists('../' . $existing_company['logo'])) {
                unlink('../' . $existing_company['logo']);
            }
        }
    }
}

// Update access_requests table
$stmt = $conn->prepare("
    UPDATE companies
    SET
        phone = ?,
        industry = ?,
        company_size = ?,
        description = ?,
        website = ?,
        address_line1 = ?,
        address_line2 = ?,
        logo = ?
    WHERE id = ?
");

$stmt->bind_param(
    "ssssssssi",
    $phone,
    $industry,
    $company_size,
    $description,
    $website,
    $address1,
    $address2,
    $logo_path,
    $company_id
);

$stmt->execute();
$stmt->close();


hirelock_log_report(
    $conn,
    (int) $company_id,
    (int) $user_id,
    'activity_log',
    'Company profile updated',
    ['action' => 'company_update', 'ip_address' => $_SERVER['REMOTE_ADDR'] ?? ''],
    'logged',
    'company',
    (int) $company_id
);


header("Location: company_profile.php?success=1");
exit;
