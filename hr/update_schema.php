<?php
require '../db_connect.php';

$queries = [
    "ALTER TABLE companies ADD COLUMN blacklisted_candidates_json LONGTEXT NULL",
    "ALTER TABLE companies ADD COLUMN data_compliance_settings_json LONGTEXT NULL",
    "ALTER TABLE applications ADD COLUMN is_do_not_hire TINYINT(1) DEFAULT 0",
    "ALTER TABLE applications ADD COLUMN data_retention_expiry DATE NULL"
];

foreach ($queries as $sql) {
    if ($conn->query($sql)) {
        echo "Successfully executed: $sql\n";
    } else {
        echo "Error or already exists: " . $conn->error . " for $sql\n";
    }
}
echo "Schema update completed.\n";
