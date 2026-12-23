<?php
session_start();
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");
include "db.php";
$user_id = intval($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { echo json_encode(["success"=>false,"error"=>"not_logged_in","message"=>"Please login first"]); exit(); }

$conn->query("CREATE TABLE IF NOT EXISTS notifications (notification_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, job_id INT, is_read TINYINT(1) DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_notifications_user (user_id, is_read)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    echo json_encode(["success"=>$stmt->execute()]); exit();
}
$stmt = $conn->prepare("SELECT notification_id, type, title, body, job_id, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->bind_param("i", $user_id); $stmt->execute();
$rows = []; $unread = 0; $res = $stmt->get_result();
while ($row = $res->fetch_assoc()) { if (!$row['is_read']) $unread++; $rows[] = $row; }
echo json_encode(["success"=>true,"unread"=>$unread,"notifications"=>$rows]);
$stmt->close(); $conn->close();
?>
