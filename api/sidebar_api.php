<?php
// api/sidebar_api.php
// API riêng để polling sidebar realtime - trả về danh sách liên hệ + last_msg + unread_count
session_start();
require_once '../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Chưa đăng nhập']);
    exit;
}

$conn = get_connection();
$current_user = $_SESSION['user_id'];

$sql = "
    SELECT 
        u.user_id,
        u.display_name,
        u.avatar_url,
        u.status,
        (
            SELECT m.content 
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.id
            JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
            JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
            WHERE c.type = 'single'
            ORDER BY m.id DESC LIMIT 1
        ) as last_msg,
        (
            SELECT MAX(m.created_at)
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.id
            JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
            JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
            WHERE c.type = 'single'
        ) as last_time,
        (
            SELECT COUNT(*)
            FROM messages m
            JOIN conversations c ON m.conversation_id = c.id
            JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
            JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
            WHERE c.type = 'single'
              AND m.sender_id = u.user_id
              AND m.is_read = 0
        ) as unread_count
    FROM user_profiles u
    WHERE u.user_id != ?
    ORDER BY last_time DESC, u.user_id ASC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iiii", $current_user, $current_user, $current_user, $current_user);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Build avatar URL cho từng user
function buildAvatar($avatar_url, $display_name) {
    if (empty($avatar_url) || $avatar_url === 'default_avatar.png') {
        return "https://ui-avatars.com/api/?name=" . urlencode($display_name) . "&background=random&color=fff&size=128";
    }
    return $avatar_url;
}

foreach ($users as &$u) {
    $u['avatar_src'] = buildAvatar($u['avatar_url'], $u['display_name']);
    $u['unread_count'] = (int)$u['unread_count'];
}

echo json_encode(['status' => 'success', 'users' => $users]);
?>