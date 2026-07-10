<?php
session_start();
require '../db_connect.php';

// Load Dompdf
require_once '../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/*
|--------------------------------------------------------------------------
| Security: Admin only
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
  http_response_code(403);
  exit('Unauthorized');
}

/*
|--------------------------------------------------------------------------
| Read query params
|--------------------------------------------------------------------------
*/
$format = $_GET['format'] ?? 'csv';     // csv | json | pdf
$range  = $_GET['range'] ?? 'current';  // current | all | last30
$status = $_GET['status'] ?? 'all';
$search = $_GET['search'] ?? '';

/*
|--------------------------------------------------------------------------
| Build WHERE conditions
|--------------------------------------------------------------------------
*/
$where = [];
$params = [];
$types  = '';

if ($status !== 'all') {
  $where[] = 'status = ?';
  $params[] = $status;
  $types   .= 's';
}

if (!empty($search)) {
  $where[] = '(company_name LIKE ? OR company_email LIKE ? OR ssm_number LIKE ?)';
  $searchLike = "%{$search}%";
  $params[] = $searchLike;
  $params[] = $searchLike;
  $params[] = $searchLike;
  $types   .= 'sss';
}

if ($range === 'last30') {
  $where[] = 'created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/*
|--------------------------------------------------------------------------
| Fetch data
|--------------------------------------------------------------------------
*/
$sql = "
  SELECT 
    id,
    company_name,
    company_email,
    ssm_number,
    status,
    created_at
  FROM companies
  $whereSQL
  ORDER BY created_at DESC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
  $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();
$data   = $result->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Human-readable range label
$rangeLabel = match ($range) {
  'current' => 'Current View (Filtered)',
  'all'     => 'All Requests',
  'last30'  => 'Last 30 Days',
  default   => '—'
};


/*
|--------------------------------------------------------------------------
| Export: CSV
|--------------------------------------------------------------------------
*/
if ($format === 'csv') {

  header('Content-Type: text/csv');
  header('Content-Disposition: attachment; filename="access_requests_' . date('Ymd_His') . '.csv"');

  $output = fopen('php://output', 'w');

  // CSV header
    fputcsv(
    $output,
    ['ID','Company Name','Email','SSM Number','Status','Created At'],
    ',',
    '"',
    '\\'
    );

  // Rows
  foreach ($data as $row) {
    fputcsv(
    $output,
    [
        $row['id'],
        $row['company_name'],
        $row['company_email'],
        $row['ssm_number'],
        ucfirst($row['status']),
        $row['created_at']
    ],
    ',',      // delimiter
    '"',      // enclosure
    '\\'      // escape character (IMPORTANT)
    );

  }

  fclose($output);
  exit;
}

/*
|--------------------------------------------------------------------------
| Export: JSON
|--------------------------------------------------------------------------
*/
if ($format === 'json') {

  header('Content-Type: application/json');
  header('Content-Disposition: attachment; filename="access_requests_' . date('Ymd_His') . '.json"');

  echo json_encode([
    'exported_at' => date('c'),
    'total'       => count($data),
    'filters'     => [
      'status' => $status,
      'search' => $search,
      'range'  => $range
    ],
    'data'        => $data
  ], JSON_PRETTY_PRINT);

  exit;
}

/*
|--------------------------------------------------------------------------
| Export: PDF
|--------------------------------------------------------------------------
*/
if ($format === 'pdf') {

  $options = new Options();
  $options->set('defaultFont', 'DejaVu Sans');
  $options->set('isRemoteEnabled', true);

  $dompdf = new Dompdf($options);

  // Build HTML
  $html = '
  <html>
  <head>
    <style>
      body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 12px;
        color: #0f172a;
      }
      h1 {
        font-size: 20px;
        margin-bottom: 5px;
      }
      .meta {
        font-size: 11px;
        color: #64748b;
        margin-bottom: 20px;
      }
      table {
        width: 100%;
        border-collapse: collapse;
      }
      th {
        background: #2563eb;
        color: #fff;
        text-align: left;
        padding: 8px;
        font-size: 11px;
      }
      td {
        padding: 8px;
        border-bottom: 1px solid #e5e7eb;
        font-size: 11px;
      }
      .status {
        font-weight: bold;
        text-transform: uppercase;
      }
      .pending { color: #92400e; }
      .approved { color: #065f46; }
      .rejected { color: #991b1b; }
    </style>
  </head>
  <body>
  ';

  $html .= '
  <h1>HIRELOCK - Access Requests Report</h1>
  <div class="meta">
    Exported at: ' . date('d M Y, h:i A') . '<br>
    Data Range: ' . htmlspecialchars($rangeLabel) . '<br><br>';

  if ($status !== 'all') {
    $html .= 'Status: ' . strtoupper(htmlspecialchars($status)) . '<br>';
  }

  if (!empty($search)) {
    $html .= 'Search: ' . htmlspecialchars($search) . '<br>';
  }

  $html .= '
  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Company</th>
        <th>Email</th>
        <th>SSM</th>
        <th>Status</th>
        <th>Submitted</th>
      </tr>
    </thead>
    <tbody>
  ';

  foreach ($data as $row) {
    $html .= '
    <tr>
      <td>' . $row['id'] . '</td>
      <td>' . htmlspecialchars($row['company_name']) . '</td>
      <td>' . htmlspecialchars($row['company_email']) . '</td>
      <td>' . htmlspecialchars($row['ssm_number']) . '</td>
      <td class="status ' . $row['status'] . '">' . strtoupper($row['status']) . '</td>
      <td>' . date('d M Y, h:i A', strtotime($row['created_at'])) . '</td>
    </tr>';
  }


  $html .= '
    </tbody>
  </table>
  </body>
  </html>
  ';

  // Render PDF
  $dompdf->loadHtml($html);
  $dompdf->setPaper('A4', 'landscape');
  $dompdf->render();

  // Download
  $dompdf->stream(
    'access_requests_' . date('Ymd_His') . '.pdf',
    ['Attachment' => true]
  );

  exit;
}

/*
|--------------------------------------------------------------------------
| Fallback
|--------------------------------------------------------------------------
*/
http_response_code(400);
exit('Invalid export format.');
