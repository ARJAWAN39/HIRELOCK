<?php
session_start();
require '../db_connect.php';
require '../includes/credential_crypto.php';
require '../includes/hirelock_schema_helpers.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!isset($_POST['job_id'])) {
    echo json_encode(['success' => false, 'message' => 'Job ID missing']);
    exit;
}

$job_id = (int) $_POST['job_id'];

function updatePublishStatus($job_id, $stage, $subtext) {
    $filePath = __DIR__ . "/publish_status_{$job_id}.json";
    file_put_contents($filePath, json_encode([
        'stage' => $stage,
        'subtext' => $subtext,
        'timestamp' => time()
    ]));
}

updatePublishStatus($job_id, 1, 'Validating job post parameters...');

$baseUrl = rtrim(BASE_URL, '/');
$apply_url = $baseUrl . "/job/apply.php?job_id=" . $job_id;

$company_id = $_SESSION['company_id'];

// 1️⃣ Fetch job details (WITHOUT skills)
$stmt = $conn->prepare("
    SELECT jp.job_title, jp.job_description, jp.job_requirements, jp.skills,
           jp.state, jp.city, jp.company_email, jp.apply_url,
           c.company_name
    FROM job_postings jp
    JOIN companies c ON c.id = jp.company_id
    WHERE jp.id = ? AND jp.company_id = ?
");
$stmt->bind_param("ii", $job_id, $company_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Job not found']);
    exit;
}

$job = $result->fetch_assoc();

if (!empty($job['apply_url'])) {
    $job['apply_url'] = preg_replace('#^https?://(www\.)?#', '', $job['apply_url']);
}

$full_description = trim($job['job_description']);

if (!empty($job['job_requirements'])) {
    $full_description .= "\n\nRequirements & Qualifications:\n";
    $full_description .= trim($job['job_requirements']);
}

$full_description .= "\n\nApply Here:\n";
$full_description .= preg_replace('#^https?://(www\.)?#', '', $apply_url);

// 2️⃣ Fetch skills from job_postings.skills
$skills = hirelock_parse_skills($job['skills'] ?? '');

// Safety check
if (empty($skills)) {
    echo json_encode([
        'success' => false,
        'message' => 'No skills found for this job'
    ]);
    exit;
}

// Convert skills to comma-separated string
$skills_string = implode(', ', $skills);

// Encode description for CLI safety
$encoded_description = base64_encode($full_description);

updatePublishStatus($job_id, 2, 'Authorizing platform secure channels...');

$companyStmt = $conn->prepare("
    SELECT jobisite_username, jobisite_password_encrypted, postjobfree_username, postjobfree_password_encrypted
    FROM companies
    WHERE id = ?
");
$companyStmt->bind_param("i", $company_id);
$companyStmt->execute();
$company = $companyStmt->get_result()->fetch_assoc();

$credMap = [];
if (!empty($company['jobisite_username']) && !empty($company['jobisite_password_encrypted'])) {
    $credMap['jobisite'] = [
        'username' => $company['jobisite_username'],
        'password' => decryptCredential($company['jobisite_password_encrypted'])
    ];
}
if (!empty($company['postjobfree_username']) && !empty($company['postjobfree_password_encrypted'])) {
    $credMap['postjobfree'] = [
        'username' => $company['postjobfree_username'],
        'password' => decryptCredential($company['postjobfree_password_encrypted'])
    ];
}

$platformConfig = [];

if (isset($credMap['jobisite'])) {
    $platformConfig['jobisite'] = [
        'script'   => 'C:\\Python\\DISCRETE1\\automation\\jobisite_post.py',
        'username' => $credMap['jobisite']['username'],
        'password' => $credMap['jobisite']['password'],
    ];
}

if (isset($credMap['postjobfree'])) {
    $platformConfig['postjobfree'] = [
        'script'   => 'C:\\Python\\DISCRETE1\\automation\\postjobfree_post.py',
        'username' => $credMap['postjobfree']['username'],
        'password' => $credMap['postjobfree']['password'],
    ];
}

$platforms = $_POST['platforms'] ?? [];


if (empty($platforms)) {
    echo json_encode([
        'success' => false,
        'message' => 'No platforms selected'
    ]);
    exit;
}

foreach ($platforms as $platform) {
    if (!isset($credMap[$platform])) {
        echo json_encode([
            'success' => false,
            'message' => "Credentials missing for platform: $platform"
        ]);
        exit;
    }
}

$allPassed = true;

// 3️⃣ Python command
$python = 'C:\\Python\\DISCRETE1\\Scripts\\python.exe';
$script = 'C:\\Python\\DISCRETE1\\automation\\jobisite_post.py';

foreach ($platforms as $platform) {

    if (!isset($platformConfig[$platform])) {
        continue;
    }

    $script   = $platformConfig[$platform]['script'];
    $username = $platformConfig[$platform]['username'];
    $password = $platformConfig[$platform]['password'];

    $platName = ($platform === 'jobisite') ? 'Jobisite' : 'Post Job Free';
    updatePublishStatus($job_id, 3, "Broadcasting listing to {$platName}...");

    $cmd =
        "\"$python\" \"$script\" " .
        escapeshellarg($job['job_title']) . ' ' .
        escapeshellarg($encoded_description) . ' ' .
        escapeshellarg($skills_string) . ' ' .
        escapeshellarg($job['state']) . ' ' .
        escapeshellarg($job['city']) . ' ' .
        escapeshellarg($job['company_email']) . ' ' .
        escapeshellarg($job['apply_url'] ?? '') . ' ' .
        escapeshellarg($username) . ' ' .
        escapeshellarg($password) . ' ' .
        escapeshellarg($job['company_name'] ?? '');

    exec($cmd . " 2>&1", $output, $status);

    $successMarker = 'Job successfully posted on PostJobFree';

    $joinedOutput = implode("\n", $output);

    if ($status !== 0 && strpos($joinedOutput, $successMarker) === false) {
        $allPassed = false;

        echo json_encode([
            'success' => false,
            'message' => "Failed to post on $platform",
            'debug' => $output
        ]);
        exit;
    }


}

// 4️⃣ Handle result
updatePublishStatus($job_id, 4, 'Finalizing active verification check...');
sleep(1);

if ($allPassed === true) {
    $update = $conn->prepare("
        UPDATE job_postings
        SET status = 'active'
        WHERE id = ? AND company_id = ?
    ");
    $update->bind_param("ii", $job_id, $company_id);
    $update->execute();

    @unlink(__DIR__ . "/publish_status_{$job_id}.json");
    echo json_encode([
        'success' => true,
        'message' => 'Job published successfully'
    ]);

    unset($_SESSION['job_id']);
    unset($_SESSION['editing_job_id']);
    unset($_SESSION['step2_data']);
    unset($_SESSION['step3_data']);
    unset($_SESSION['form_errors']);


} else {
    @unlink(__DIR__ . "/publish_status_{$job_id}.json");
    echo json_encode([
        'success' => false,
        'message' => 'Automation failed',
        'debug' => $output
    ]);
}
