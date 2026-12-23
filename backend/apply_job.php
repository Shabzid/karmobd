<?php
session_start();
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

include "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request method."]);
    exit();
}

$user_id = intval($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
    echo json_encode(["success" => false, "error" => "not_logged_in", "message" => "Please login first"]);
    exit();
}
$job_id  = intval($_POST['job_id'] ?? 0);
$message = trim($_POST['message']  ?? '');

if ($job_id <= 0) {
    echo json_encode(["success" => false, "message" => "Invalid job ID."]);
    exit();
}

$role = $conn->prepare("SELECT role FROM users WHERE user_id = ? LIMIT 1");
$role->bind_param("i", $user_id);
$role->execute();
$role_row = $role->get_result()->fetch_assoc();
$role->close();
if (!$role_row || $role_row['role'] !== 'teen') {
    echo json_encode(["success" => false, "message" => "Only teen accounts can apply for jobs."]);
    exit();
}

$job = $conn->prepare("SELECT status FROM jobs WHERE job_id = ? LIMIT 1");
$job->bind_param("i", $job_id);
$job->execute();
$job_row = $job->get_result()->fetch_assoc();
$job->close();
if (!$job_row) {
    echo json_encode(["success" => false, "message" => "Job not found."]);
    exit();
}
if ($job_row['status'] !== 'open') {
    echo json_encode(["success" => false, "message" => "This job is no longer accepting applications."]);
    exit();
}

/* ── Block check: cannot apply if either side blocked the other ── */
$conn->query("CREATE TABLE IF NOT EXISTS blocked_users (blocker_id INT NOT NULL, blocked_id INT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (blocker_id, blocked_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$emp = $conn->prepare("SELECT employer_id FROM jobs WHERE job_id = ? LIMIT 1");
$emp->bind_param("i", $job_id); $emp->execute();
$employer_id = intval($emp->get_result()->fetch_assoc()['employer_id'] ?? 0); $emp->close();
$blk = $conn->prepare("SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?) LIMIT 1");
$blk->bind_param("iiii", $user_id, $employer_id, $employer_id, $user_id); $blk->execute(); $blk->store_result();
if ($blk->num_rows > 0) { echo json_encode(["success"=>false,"message"=>"You cannot apply to this job."]); $blk->close(); exit(); }
$blk->close();

/* ── Check duplicate ── */
$check = $conn->prepare("SELECT application_id FROM applications WHERE user_id = ? AND job_id = ?");
if (!$check) {
    echo json_encode(["success" => false, "message" => "DB Error: " . $conn->error]);
    exit();
}
$check->bind_param("ii", $user_id, $job_id);
$check->execute();
$check->store_result();
if ($check->num_rows > 0) {
    echo json_encode(["success" => false, "message" => "You have already applied for this job."]);
    $check->close();
    exit();
}
$check->close();

/* ── Insert ── */
$stmt = $conn->prepare("INSERT INTO applications (user_id, job_id, message, status) VALUES (?, ?, ?, 'pending')");
if (!$stmt) {
    echo json_encode(["success" => false, "message" => "DB Error: " . $conn->error]);
    exit();
}
$stmt->bind_param("iis", $user_id, $job_id, $message);

if ($stmt->execute()) {
    /* Notify the employer (in-app notification) */
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (notification_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, job_id INT, is_read TINYINT(1) DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_notifications_user (user_id, is_read)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $info = $conn->prepare("SELECT j.employer_id, j.title, u.name FROM jobs j JOIN users u ON u.user_id = ? WHERE j.job_id = ? LIMIT 1");
    $info->bind_param("ii", $user_id, $job_id); $info->execute();
    if ($row = $info->get_result()->fetch_assoc()) {
        $title = "New application for " . $row['title'];
        $body  = $row['name'] . " applied to your job.";
        $note = $conn->prepare("INSERT INTO notifications (user_id, type, title, body, job_id) VALUES (?, 'application', ?, ?, ?)");
        $note->bind_param("issi", $row['employer_id'], $title, $body, $job_id);
        $note->execute(); $note->close();
    }
    $info->close();
    echo json_encode(["success" => true, "message" => "Applied Successfully"]);
} else {
    echo json_encode(["success" => false, "message" => "Error: " . $conn->error]);
}

$stmt->close();
$conn->close();
