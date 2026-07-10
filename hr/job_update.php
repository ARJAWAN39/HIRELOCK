<?php
session_start();
require '../db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header("Location: ../login.php");
    exit;
}

$required = [
    'job_id','job_title','job_description','skills',
    'job_type','state','company_email'
];

foreach ($required as $field) {
    if (empty($_POST[$field])) {
        die("Missing field: $field");
    }
}

$job_id          = (int) $_POST['job_id'];
$company_id      = $_SESSION['company_id'];

$stmt = $conn->prepare("
    UPDATE job_postings
    SET job_title = ?,
        job_description = ?,
        skills = ?,
        job_type = ?,
        state = ?,
        city = ?,
        company_email = ?,
        salary_range = ?
    WHERE id = ? AND company_id = ?
");

$stmt->bind_param(
    "ssssssssii",
    $_POST['job_title'],
    $_POST['job_description'],
    $_POST['skills'],
    $_POST['job_type'],
    $_POST['state'],
    $_POST['city'],
    $_POST['company_email'],
    $_POST['salary_range'],
    $job_id,
    $company_id
);

$stmt->execute();

header("Location: job_select_platform.php?job_id=" . $job_id);
exit;
