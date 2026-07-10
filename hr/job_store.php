<?php
session_start();
require '../db_connect.php';

// Security check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

// Required fields (aligned with form)
$required = [
    'job_title',
    'job_description',
    'skills',
    'job_type',
    'state',
    'company_email',
    'action'
];

foreach ($required as $field) {
    if (empty($_POST[$field])) {
        die("Missing required field: " . $field);
    }
}

// Collect session data
$company_id = $_SESSION['company_id'];
$hr_user_id = $_SESSION['user_id'];

// Collect form data
$job_title       = trim($_POST['job_title']);
$job_description = trim($_POST['job_description']);
$job_type        = $_POST['job_type'];
$state           = $_POST['state'];
$city            = trim($_POST['city'] ?? '');
$company_email   = trim($_POST['company_email']);
$salary_range    = $_POST['salary_range'] ?? null;
$job_requirements = trim($_POST['job_requirements'] ?? '');

// Combine skills into ONE string (for DB + Selenium)
$skills_combined = trim($_POST['skills']); // already comma-separated

// Status logic
$action = $_POST['action'] ?? 'draft';
$status = ($action === 'publish') ? 'Active' : 'Draft';


// 1️⃣ Insert job (without apply_url first)
$stmt = $conn->prepare("
    INSERT INTO job_postings
    (company_id, job_title, job_description, skills, job_type,
     state, city, company_email, salary_range, status, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

$stmt->bind_param(
    "isssssssss",
    $company_id,
    $job_title,
    $job_description,
    $skills_combined,
    $job_type,
    $state,
    $city,
    $company_email,
    $salary_range,
    $status
);

if (!$stmt->execute()) {
    die("Job insert failed: " . $stmt->error);
}

// 2️⃣ Generate apply URL
$job_id = $stmt->insert_id;
$apply_url = rtrim(BASE_URL, '/') . "/job/apply.php?job_id=" . $job_id;

// 3️⃣ Update job with apply_url
$update = $conn->prepare("
    UPDATE job_postings
    SET apply_url = ?
    WHERE id = ?
");
$update->bind_param("si", $apply_url, $job_id);
$update->execute();

// 4️⃣ Redirect logic
if ($status === 'Draft') {
    header("Location: job_postings.php?status=draft_saved");
    exit;
} else {
    header("Location: job_select_platform.php?job_id=" . $job_id);
    exit;
}

