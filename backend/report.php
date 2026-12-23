<?php
session_start();
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");
include "db.php";
$user_id = intval($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { echo json_encode(["success"=>false,"error"=>"not_logged_in","message"=>"Please login first"]); exit(); }

if ($_SERVER["REQUEST_METHOD"] !== "POST") { echo json_encode(["success"=>false,"message"=>"Invalid request method."]); exit(); }
$conn->query("CREATE TABLE IF NOT EXISTS reports (report_id INT AUTO_INCREMENT PRIMARY KEY, reporter_id INT NOT NULL, reported_user_id INT, job_id INT, reason VARCHAR(120) NOT NULL, details TEXT, status ENUM('open','reviewed','dismissed') DEFAULT 'open', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_reports_status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$reported_user_id = intval($_POST['reported_user_id'] ?? 0) ?: null;
$job_id = intval($_POST['job_id'] ?? 0) ?: null;
$reason = trim($_POST['reason'] ?? '');
$details = trim($_POST['details'] ?? '');
if ($reason === '' || ($reported_user_id === null && $job_id === null)) {
    echo json_encode(["success"=>false,"message"=>"Please choose a reason and a job or user to report."]); exit();
}
if ($reported_user_id === $user_id) { echo json_encode(["success"=>false,"message"=>"You cannot report yourself."]); exit(); }
$stmt = $conn->prepare("INSERT INTO reports (reporter_id, reported_user_id, job_id, reason, details) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("iiiss", $user_id, $reported_user_id, $job_id, $reason, $details);
echo json_encode($stmt->execute()
    ? ["success"=>true,"message"=>"Report submitted. Our team will review it."]
    : ["success"=>false,"message"=>"Could not submit report."]);
$stmt->close(); $conn->close();
?>
