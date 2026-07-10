<?php

function hirelock_skill_catalog() {
    return [
        'IT & Software' => ['JavaScript', 'React', 'Node.js', 'PHP', 'Python', 'Java', 'C++', 'MySQL', 'REST API', 'AWS', 'Angular', 'Vue', 'SQL', 'Docker'],
        'Engineering' => ['AutoCAD', 'MATLAB', 'PLC', 'SolidWorks', 'Python', 'Project Planning'],
        'Administration' => ['Administrative Support', 'Data Entry', 'Microsoft Word', 'Excel', 'Scheduling', 'Documentation'],
        'Business' => ['Business Analysis', 'Project Management', 'Communication', 'Leadership', 'Presentation'],
        'Education' => ['Teaching', 'Curriculum Design', 'Classroom Management', 'Assessment'],
        'Design' => ['Figma', 'Adobe XD', 'Photoshop', 'Illustrator', 'UI Design', 'UX Research'],
        'Marketing' => ['SEO', 'Content Writing', 'Social Media', 'Google Analytics', 'Campaign Management'],
        'Finance' => ['Financial Analysis', 'Accounting', 'Budgeting', 'Excel', 'QuickBooks'],
        'Customer Service' => ['Customer Support', 'CRM', 'Communication', 'Problem Solving'],
        'Healthcare' => ['Patient Care', 'Medical Records', 'Clinical Support']
    ];
}

function hirelock_skill_categories() {
    $rows = [];
    $i = 1;
    foreach (hirelock_skill_catalog() as $category => $skills) {
        $rows[] = [
            'id' => $i++,
            'category_name' => $category,
            'parent_category' => in_array($category, ['IT & Software', 'Engineering'], true) ? 'Technical' : 'General',
            'description' => $category . ' roles',
            'is_active' => 1
        ];
    }
    return $rows;
}

function hirelock_parse_skills($skills) {
    if (is_array($skills)) {
        $items = $skills;
    } else {
        $items = preg_split('/,/', (string) $skills);
    }

    $items = array_map(function ($value) {
        return trim((string) $value);
    }, $items);

    $items = array_values(array_filter($items, function ($value) {
        return $value !== '';
    }));

    return array_values(array_unique($items));
}

function hirelock_skills_string($skills) {
    return implode(',', hirelock_parse_skills($skills));
}

function hirelock_company_credentials($company) {
    return [
        'jobisite' => [
            'username' => $company['jobisite_username'] ?? '',
            'password_encrypted' => $company['jobisite_password_encrypted'] ?? ''
        ],
        'postjobfree' => [
            'username' => $company['postjobfree_username'] ?? '',
            'password_encrypted' => $company['postjobfree_password_encrypted'] ?? ''
        ]
    ];
}

function hirelock_log_report($conn, $company_id, $user_id, $report_type, $title, $payload = [], $status = 'logged', $related_type = null, $related_id = null) {
    $payload_json = json_encode($payload);
    $stmt = $conn->prepare("
        INSERT INTO reports
        (company_id, user_id, report_type, title, payload_json, status, related_type, related_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param(
        "iisssssi",
        $company_id,
        $user_id,
        $report_type,
        $title,
        $payload_json,
        $status,
        $related_type,
        $related_id
    );
    $stmt->execute();
    $stmt->close();
}
