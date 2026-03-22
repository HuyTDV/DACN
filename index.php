<?php
session_start(); // Bật phiên làm việc để nhớ người dùng

// Kiểm tra xem người dùng đã có thẻ (Session) chưa
if (!isset($_SESSION['user_id'])) {
    // Chưa có -> Gọi giao diện đăng nhập ra
    require_once 'views/login.php';
} else {
    // Đã có -> Mời vào nhà
    require_once 'views/home.php';
}
?>