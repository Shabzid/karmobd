<?php
session_start();
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");

include "db.php";

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "error" => "not_logged_in"]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "error" => "invalid_method"]);
    exit();
}

$sender_id   = intval($_SESSION['user_id']);
$receiver_id = intval($_POST['receiver_id'] ?? 0);
$job_id      = intval($_POST['job_id']      ?? 0);
$content     = trim($_POST['content']       ?? '');

if ($receiver_id <= 0 || $job_id <= 0 || $content === '') {
    echo json_encode(["success" => false, "error" => "missing_fields"]);
    exit();
}

if (strlen($content) > 2000) {
    echo json_encode(["success" => false, "error" => "message_too_long"]);
    exit();
}

if ($sender_id === $receiver_id) {
    echo json_encode(["success" => false, "error" => "cannot_message_yourself"]);
    exit();
}

// Verify the conversation is allowed: check application exists between these parties for this job
// (employer or teen can message the other)
$checkStmt = $conn->prepare("
    SELECT a.application_id FROM applications a
    JOIN jobs j ON j.job_id = a.job_id
    WHERE a.job_id = ?
      AND (
        (a.user_id = ? AND j.employer_id = ?)
        OR
        (a.user_id = ? AND j.employer_id = ?)
      )
      AND a.status = 'accepted'
    LIMIT 1
");
$checkStmt->bind_param("iiiii", $job_id, $sender_id, $receiver_id, $receiver_id, $sender_id);
$checkStmt->execute();
$checkStmt->store_result();
if ($checkStmt->num_rows === 0) {
    echo json_encode(["success" => false, "error" => "not_authorized"]);
    $checkStmt->close();
    exit();
}
$checkStmt->close();

// Block check: either side blocked the other
$conn->query("CREATE TABLE IF NOT EXISTS blocked_users (blocker_id INT NOT NULL, blocked_id INT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (blocker_id, blocked_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$blk = $conn->prepare("SELECT 1 FROM blocked_users WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?) LIMIT 1");
$blk->bind_param("iiii", $sender_id, $receiver_id, $receiver_id, $sender_id); $blk->execute(); $blk->store_result();
if ($blk->num_rows > 0) { echo json_encode(["success"=>false,"error"=>"blocked","message"=>"Messaging is blocked between you and this user."]); $blk->close(); exit(); }
$blk->close();

// Ensure messages table exists
$conn->query("CREATE TABLE IF NOT EXISTS messages (
    message_id   INT AUTO_INCREMENT PRIMARY KEY,
    sender_id    INT NOT NULL,
    receiver_id  INT NOT NULL,
    job_id       INT NOT NULL,
    content      TEXT NOT NULL,
    sent_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
    is_read      TINYINT(1) DEFAULT 0,
    FOREIGN KEY (sender_id)   REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (job_id)      REFERENCES jobs(job_id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, job_id, content) VALUES (?, ?, ?, ?)");
$stmt->bind_param("iiis", $sender_id, $receiver_id, $job_id, $content);

if ($stmt->execute()) {
    /* Notify the receiver (in-app notification) */
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (notification_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, type VARCHAR(40) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, job_id INT, is_read TINYINT(1) DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_notifications_user (user_id, is_read)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $who = $conn->prepare("SELECT name FROM users WHERE user_id = ? LIMIT 1");
    $who->bind_param("i", $sender_id); $who->execute();
    $sender_name = $who->get_result()->fetch_assoc()['name'] ?? 'Someone'; $who->close();
    $title = "New message from " . $sender_name;
    $note = $conn->prepare("INSERT INTO notifications (user_id, type, title, body, job_id) VALUES (?, 'message', ?, ?, ?)");
    $note->bind_param("issi", $receiver_id, $title, $content, $job_id);
    $note->execute(); $note->close();
    echo json_encode([
        "success"    => true,
        "message_id" => $stmt->insert_id,
        "sent_at"    => date("Y-m-d H:i:s")
    ]);
} else {
    echo json_encode(["success" => false, "error" => "db_error"]);
}

$stmt->close();
$conn->close();
?>
