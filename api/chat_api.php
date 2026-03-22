<?php
session_start();
require_once '../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Chưa đăng nhập']);
    exit;
}

$conn = get_connection();
$current_user = $_SESSION['user_id'];
$partner_id   = $_POST['partner_id'] ?? 0;
$action       = $_POST['action'] ?? 'fetch';
$content      = $_POST['content'] ?? '';

if (!$partner_id) {
    echo json_encode(['error' => 'Thiếu thông tin người nhận']);
    exit;
}

// ============================================================
// 1. TÌM HOẶC TẠO PHÒNG CHAT 1-1
// ============================================================
$sql_find_conv = "
    SELECT c.id FROM conversations c
    JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
    JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = ?
    WHERE c.type = 'single'
    LIMIT 1
";
$stmt = $conn->prepare($sql_find_conv);
$stmt->bind_param("ii", $current_user, $partner_id);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows > 0) {
    $conversation_id = $res->fetch_assoc()['id'];
} else {
    $conn->query("INSERT INTO conversations (type) VALUES ('single')");
    $conversation_id = $conn->insert_id;
    $stmt_add = $conn->prepare("INSERT INTO participants (conversation_id, user_id) VALUES (?, ?), (?, ?)");
    $stmt_add->bind_param("iiii", $conversation_id, $current_user, $conversation_id, $partner_id);
    $stmt_add->execute();
}

// ============================================================
// 2. GỬI TIN NHẮN VĂN BẢN
// ============================================================
if ($action === 'send' && !empty($content)) {
    $msg_type = 'text';
    $stmt_send = $conn->prepare(
        "INSERT INTO messages (conversation_id, sender_id, content, message_type) VALUES (?, ?, ?, ?)"
    );
    $stmt_send->bind_param("iiss", $conversation_id, $current_user, $content, $msg_type);
    echo json_encode(['status' => $stmt_send->execute() ? 'success' : 'error']);
    exit;
}

// ============================================================
// 3. GỬI ẢNH / FILE
// ============================================================
if ($action === 'send_image') {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['status' => 'error', 'msg' => 'Không có file hoặc lỗi upload']);
        exit;
    }

    $upload_dir = '../assets/uploads/chat/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

    $file_tmp  = $_FILES['file']['tmp_name'];
    $file_name = $_FILES['file']['name'];
    $file_ext  = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $file_size = $_FILES['file']['size'];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file_tmp);
    finfo_close($finfo);

    $image_mimes   = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $file_mimes    = ['application/pdf', 'application/msword',
                      'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                      'text/plain'];
    $allowed_mimes = array_merge($image_mimes, $file_mimes);

    if (!in_array($mime, $allowed_mimes)) {
        echo json_encode(['status' => 'error', 'msg' => 'Loại file không được phép']);
        exit;
    }
    if ($file_size > 10 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'msg' => 'File quá lớn (tối đa 10MB)']);
        exit;
    }

    $new_name  = 'chat_' . $current_user . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $file_ext;
    $dest_path = $upload_dir . $new_name;

    if (!move_uploaded_file($file_tmp, $dest_path)) {
        echo json_encode(['status' => 'error', 'msg' => 'Lưu file thất bại']);
        exit;
    }

    $db_path  = 'assets/uploads/chat/' . $new_name;
    $msg_type = in_array($mime, $image_mimes) ? 'image' : 'file';

    $stmt_img = $conn->prepare(
        "INSERT INTO messages (conversation_id, sender_id, content, message_type) VALUES (?, ?, ?, ?)"
    );
    $stmt_img->bind_param("iiss", $conversation_id, $current_user, $db_path, $msg_type);

    if ($stmt_img->execute()) {
        $msg_id   = $conn->insert_id;
        $stmt_att = $conn->prepare(
            "INSERT INTO attachments (message_id, file_path, file_type) VALUES (?, ?, ?)"
        );
        $stmt_att->bind_param("iss", $msg_id, $db_path, $mime);
        $stmt_att->execute();
        echo json_encode(['status' => 'success', 'path' => $db_path, 'type' => $msg_type,
                          'original_name' => htmlspecialchars($file_name)]);
    } else {
        echo json_encode(['status' => 'error']);
    }
    exit;
}

// ============================================================
// 4. LẤY TIN NHẮN — chỉ 50 tin gần nhất
// ============================================================
if ($action === 'fetch') {
    $stmt_fetch = $conn->prepare("
        SELECT sender_id, content, message_type,
               DATE_FORMAT(created_at, '%H:%i') as time
        FROM (
            SELECT sender_id, content, message_type, created_at, id
            FROM messages
            WHERE conversation_id = ?
            ORDER BY id DESC
            LIMIT 50
        ) AS last50
        ORDER BY id ASC
    ");
    $stmt_fetch->bind_param("i", $conversation_id);
    $stmt_fetch->execute();
    $msgs = $stmt_fetch->get_result()->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['status' => 'success', 'messages' => $msgs]);
    exit;
}

// ============================================================
// 5. ĐÁNH DẤU ĐÃ ĐỌC
// ============================================================
if ($action === 'mark_read') {
    $stmt_read = $conn->prepare(
        "UPDATE messages SET is_read = 1 WHERE conversation_id = ? AND sender_id = ? AND is_read = 0"
    );
    $stmt_read->bind_param("ii", $conversation_id, $partner_id);
    $stmt_read->execute();
    echo json_encode(['status' => 'success']);
    exit;
}

// ============================================================
// 6. TYPING INDICATOR — dùng cột status + last_active (không cần đổi schema)
//    Khi gõ:  status = 'typing:{conv_id}', last_active = NOW()
//    Khi dừng: status = 'online'
//    Khi check: xem đối phương có status khớp VÀ last_active < 4 giây
// ============================================================
if ($action === 'set_typing') {
    $typing_status = 'typing:' . $conversation_id;
    $stmt_t = $conn->prepare(
        "UPDATE user_profiles SET status = ?, last_active = NOW() WHERE user_id = ?"
    );
    $stmt_t->bind_param("si", $typing_status, $current_user);
    $stmt_t->execute();
    echo json_encode(['status' => 'success']);
    exit;
}

if ($action === 'stop_typing') {
    $stmt_s = $conn->prepare(
        "UPDATE user_profiles SET status = 'online' WHERE user_id = ?"
    );
    $stmt_s->bind_param("i", $current_user);
    $stmt_s->execute();
    echo json_encode(['status' => 'success']);
    exit;
}

if ($action === 'get_typing') {
    $typing_status = 'typing:' . $conversation_id;
    $stmt_c = $conn->prepare(
        "SELECT 1 FROM user_profiles
         WHERE user_id = ?
           AND status = ?
           AND last_active >= NOW() - INTERVAL 4 SECOND"
    );
    $stmt_c->bind_param("is", $partner_id, $typing_status);
    $stmt_c->execute();
    $is_typing = $stmt_c->get_result()->num_rows > 0;
    echo json_encode(['status' => 'success', 'is_typing' => $is_typing]);
    exit;
}

echo json_encode(['error' => 'Hành động không hợp lệ']);
?>