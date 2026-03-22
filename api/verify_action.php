<?php
session_start();
require_once '../config/database.php';

$conn = get_connection();
$user_otp = $_POST['user_otp'] ?? '';

// Kiểm tra xem có dữ liệu tạm trong Phòng chờ không
if (!isset($_SESSION['otp']) || !isset($_SESSION['temp_email']) || !isset($_SESSION['otp_expires'])) {
    $_SESSION['error'] = "Phiên xác minh không hợp lệ. Vui lòng quay lại Đăng ký!";
    header("Location: ../views/verify.php");
    exit();
}

// Kiểm tra xem đồng hồ đã điểm quá hạn chưa
if (time() > $_SESSION['otp_expires']) {
    // Chỉ xóa mã OTP, giữ lại email để giao diện hiển thị không bị lỗi
    unset($_SESSION['otp']);
    unset($_SESSION['otp_expires']);
    
    $_SESSION['error'] = "Mã OTP đã hết hạn! Vui lòng Đăng ký lại.";
    header("Location: ../views/verify.php"); // Bắn ngược lại trang giao diện
    exit();
}

$real_otp = $_SESSION['otp'];
$email = $_SESSION['temp_email'];
$hashed_password = $_SESSION['temp_password'];

if ($user_otp == $real_otp) {
    // ---------------- XÁC MINH THÀNH CÔNG ----------------
    $stmt = $conn->prepare("INSERT INTO users (email, password) VALUES (?, ?)");
    $stmt->bind_param("ss", $email, $hashed_password);
    
    if ($stmt->execute()) {
        $new_user_id = $stmt->insert_id; 
        
        $display_name = explode('@', $email)[0];
        $stmt_profile = $conn->prepare("INSERT INTO user_profiles (user_id, display_name, status) VALUES (?, ?, 'online')");
        $stmt_profile->bind_param("is", $new_user_id, $display_name);
        $stmt_profile->execute();
        
        // Dọn dẹp RAM
        unset($_SESSION['otp']);
        unset($_SESSION['temp_email']);
        unset($_SESSION['temp_password']);
        unset($_SESSION['otp_expires']);
        
        // Cấp thẻ và cho vào nhà
        $_SESSION['user_id'] = $new_user_id;
        header("Location: ../index.php");
        exit();
    } else {
        $_SESSION['error'] = "Lỗi hệ thống khi lưu Database!";
        header("Location: ../views/verify.php");
        exit();
    }
} else {
    // ---------------- NHẬP SAI MÃ ----------------
    $_SESSION['error'] = "Mã OTP không chính xác! Vui lòng thử lại.";
    header("Location: ../views/verify.php");
    exit();
}
?>