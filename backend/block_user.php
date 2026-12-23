<?php
session_start();
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");
include "db.php";
$user_id = intval($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { echo json_encode(["success"=>false,"error"=>"not_logged_in","message"=>"Please login first"]); exit(); }

$conn->query("CREATE TABLE IF NOT EXISTS blocked_users (blocker_id INT NOT NULL, blocked_id INT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (blocker_id, blocked_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $stmt = $conn->prepare("SELECT b.blocked_id, u.name, b.created_at FROM blocked_users b LEFT JOIN users u ON u.user_id = b.blocked_id WHERE b.blocker_id = ? ORDER BY b.created_at DESC");
    $stmt->bind_param("i", $user_id); $stmt->execute();
    $rows = []; $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $rows[] = $row;
    echo json_encode(["success"=>true,"blocked"=>$rows]); exit();
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") { echo json_encode(["success"=>false,"message"=>"Invalid request method."]); exit(); }
$blocked_id = intval($_POST['blocked_id'] ?? 0);
$action = $_POST['action'] ?? 'block';
if ($blocked_id <= 0 || $blocked_id === $user_id) { echo json_encode(["success"=>false,"message"=>"Invalid user."]); exit(); }
if ($action === 'unblock') {
    $stmt = $conn->prepare("DELETE FROM blocked_users WHERE blocker_id = ? AND blocked_id = ?");
    $stmt->bind_param("ii", $user_id, $blocked_id);
    echo json_encode(["success"=>$stmt->execute(),"message"=>"User unblocked."]);
} else {
    $stmt = $conn->prepare("INSERT IGNORE INTO blocked_users (blocker_id, blocked_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $user_id, $blocked_id);
    echo json_encode(["success"=>$stmt->execute(),"message"=>"User blocked. They can no longer message you."]);
}
$stmt->close(); $conn->close();
?>
