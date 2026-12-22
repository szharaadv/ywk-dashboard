<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
require_once '../config/kaizen_api.php';

// Kaizen Analytics kumulatif FY berjalan dari kaizen-dashboard.yadin.com
$data = getKaizenAnalyticsFromRequest();
if ($data === null) {
    echo json_encode(['error' => 'Failed to fetch data']);
    exit;
}
unset($data['dept_people']);
echo json_encode($data);
