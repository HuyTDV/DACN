<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

require_once '../config/database.php';
$conn = get_connection();
$user_id = $_SESSION['user_id'];

$display_name = trim($_POST['display_name'] ?? '');
$theme = $_POST['theme_preference'] ?? 'light';

// Whitelist theme hợp lệ để tránh inject giá trị rác vào DB
$allowed_themes = ['light', 'dark', 'xmas', 'tet'];
if (!in_array($theme, $allowed_themes)) {
    $theme = 'light';
}

// 1. Cập nhật tên + theme
if (!empty($display_name)) {
    $stmt = $conn->prepare("UPDATE user_profiles SET display_name = ?, theme_preference = ? WHERE user_id = ?");
    $stmt->bind_param("ssi", $display_name, $theme, $user_id);
    $stmt->execute();
    $_SESSION['user_theme'] = $theme;
}

// 2. Xử lý upload ảnh
if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
    $upload_dir = '../assets/uploads/avatars/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $file_tmp = $_FILES['avatar']['tmp_name'];
    $file_name = $_FILES['avatar']['name'];
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $allowed_exts = ['jpg', 'jpeg', 'png'];

    // Kiểm tra thêm MIME type thực sự (không chỉ dựa vào extension)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file_tmp);
    finfo_close($finfo);
    $allowed_mimes = ['image/jpeg', 'image/png'];

    if (in_array($file_ext, $allowed_exts) && in_array($mime, $allowed_mimes)) {
        // Giới hạn 5MB
        if ($_FILES['avatar']['size'] <= 5 * 1024 * 1024) {
            $new_file_name = 'avatar_' . $user_id . '_' . time() . '.' . $file_ext;
            $dest_path = $upload_dir . $new_file_name;

            if (move_uploaded_file($file_tmp, $dest_path)) {
                $db_path = 'assets/uploads/avatars/' . $new_file_name;
                $stmt2 = $conn->prepare("UPDATE user_profiles SET avatar_url = ? WHERE user_id = ?");
                $stmt2->bind_param("si", $db_path, $user_id);
                $stmt2->execute();
            }
        }
    }
}

// FIX: Redirect về trang profile kèm thông báo thành công, thay vì về index
header("Location: ../views/profile.php?saved=1");
exit();
?>