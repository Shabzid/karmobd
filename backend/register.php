<?php
header("Access-Control-Allow-Origin: http://localhost");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");
header("Access-Control-Allow-Methods: POST");

include "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request method."]);
    exit();
}

$name  = trim($_POST['name']  ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$pw    = $_POST['password']   ?? '';
$age   = intval($_POST['age'] ?? 0);
$role  = $_POST['role']       ?? 'teen';
$dob   = trim($_POST['date_of_birth'] ?? '');
$guardian_name    = trim($_POST['guardian_name'] ?? '');
$guardian_phone   = trim($_POST['guardian_phone'] ?? '');
$guardian_consent = intval($_POST['guardian_consent'] ?? 0) === 1 ? 1 : 0;

/* ── Validate ─────────────────────────────────── */
if (empty($name) || empty($email) || empty($pw)) {
    echo json_encode(["success" => false, "message" => "Name, email, and password are required."]);
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(["success" => false, "message" => "Invalid email address."]);
    exit();
}

if (strlen($pw) < 8) {
    echo json_encode(["success" => false, "message" => "Password must be at least 8 characters."]);
    exit();
}

$role = in_array($role, ['teen', 'employer']) ? $role : 'teen';

/* ── Age verification & guardian consent ──────── */
if ($dob !== '') {
    $birth = DateTime::createFromFormat('Y-m-d', $dob);
    if (!$birth || $birth->format('Y-m-d') !== $dob) {
        echo json_encode(["success" => false, "message" => "Please enter a valid date of birth."]);
        exit();
    }
    $age = $birth->diff(new DateTime('today'))->y;
}
if ($role === 'teen') {
    if ($age < 13 || $age > 19) {
        echo json_encode(["success" => false, "message" => "Teen accounts are for ages 13-19. Please check your date of birth."]);
        exit();
    }
    if ($age < 18 && ($guardian_name === '' || strlen(preg_replace('/\D/', '', $guardian_phone)) < 11 || $guardian_consent !== 1)) {
        echo json_encode(["success" => false, "message" => "Under-18 accounts need a guardian's name, phone number, and consent."]);
        exit();
    }
} elseif ($age > 0 && $age < 18) {
    echo json_encode(["success" => false, "message" => "Employer accounts must be 18 or older."]);
    exit();
}

/* ── Check duplicate email (prepared statement) ── */
$check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo json_encode(["success" => false, "message" => "This email is already registered. Please sign in."]);
    $check->close();
    exit();
}
$check->close();

/* ── Hash password & insert ──────────────────── */
$hashed = password_hash($pw, PASSWORD_DEFAULT);

/* Add safety columns on older databases (ignored if they already exist) */
foreach (["date_of_birth DATE", "guardian_name VARCHAR(100)", "guardian_phone VARCHAR(30)", "guardian_consent TINYINT(1) DEFAULT 0"] as $col) {
    @$conn->query("ALTER TABLE users ADD COLUMN $col");
}
$dob_value = $dob !== '' ? $dob : null;
$stmt = $conn->prepare("INSERT INTO users (name, email, phone, password, age, role, date_of_birth, guardian_name, guardian_phone, guardian_consent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("ssssissssi", $name, $email, $phone, $hashed, $age, $role, $dob_value, $guardian_name, $guardian_phone, $guardian_consent);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "User Registered Successfully"]);
} else {
    echo json_encode(["success" => false, "message" => "Registration failed: " . $conn->error]);
}

$stmt->close();
$conn->close();
?>
