<?php
session_start();
session_destroy(); // Xé bỏ thẻ vào cửa
header("Location: ../index.php"); // Đuổi ra lại trang đăng nhập
?>