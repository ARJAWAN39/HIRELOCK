<?php
require 'db_connect.php';

// Auto-close jobs where closing date has passed
$sql = "UPDATE job_postings 
        SET status = 'closed', 
            last_updated = NOW() 
        WHERE status = 'active' 
        AND closing_date IS NOT NULL 
        AND closing_date < CURDATE()
        AND is_auto_close = 1";

$conn->query($sql);
echo "Auto-closed expired jobs.";
?>