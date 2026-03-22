<?php
// Cấu hình các thông số kết nối
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'vibechat-db'); // Đã khớp với tên DB của bạn

// Hàm kết nối Database để dùng chung cho toàn hệ thống
function get_connection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    // Kiểm tra kết nối
    if ($conn->connect_error) {
        die("Lỗi kết nối hệ thống: " . $conn->connect_error);
    }
    
    // Thiết lập font chữ tiếng Việt (utf8mb4) để không bị lỗi dấu
    $conn->set_charset("utf8mb4");
    
    return $conn;
}
?>