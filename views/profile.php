<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit(); }
require_once '../config/database.php';
$conn = get_connection();
$user_id = $_SESSION['user_id'];

// Lấy thông tin user
$stmt = $conn->prepare("SELECT display_name, avatar_url, theme_preference FROM user_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();

$current_theme = $profile['theme_preference'] ?? 'light';

// Xây dựng URL avatar
$avatar_src = (empty($profile['avatar_url']) || $profile['avatar_url'] === 'default_avatar.png')
    ? "https://ui-avatars.com/api/?name=" . urlencode($profile['display_name']) . "&background=random&color=fff&size=128"
    : "../" . $profile['avatar_url'];

// Thông báo sau khi lưu
$success_msg = isset($_GET['saved']) ? 'Đã lưu thay đổi thành công! ✅' : '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cài đặt cá nhân - VibeChat</title>
    <!-- FIX: đường dẫn CSS đúng từ views/ -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body data-theme="<?php echo htmlspecialchars($current_theme); ?>">
    <div class="auth-container" style="max-width: 520px;">
        <div class="auth-box">

            <div style="text-align: left; margin-bottom: 20px;">
                <a href="../index.php" style="color: var(--text-secondary); text-decoration: none; font-size: 16px; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-arrow-left"></i> Quay lại chat
                </a>
            </div>

            <h2 style="font-size: 30px; margin-bottom: 8px;">Cài đặt Hồ sơ</h2>
            <p style="font-size: 15px; margin-bottom: 28px;">Cập nhật tên hiển thị, avatar và giao diện</p>

            <?php if ($success_msg): ?>
                <div style="background: #d4edda; color: #155724; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-size: 15px;">
                    <?php echo $success_msg; ?>
                </div>
            <?php endif; ?>

            <!-- FIX: action trỏ đúng về api/update_profile.php từ gốc dự án -->
            <form action="../api/update_profile.php" method="POST" enctype="multipart/form-data">

                <!-- Avatar preview -->
                <div style="margin-bottom: 24px; text-align: center;">
                    <img id="avatar-preview" src="<?php echo $avatar_src; ?>" alt="Avatar"
                         style="width: 110px; height: 110px; border-radius: 50%; object-fit: cover;
                                margin-bottom: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.12); cursor: pointer;"
                         onclick="document.getElementById('avatar-input').click()"
                         title="Bấm để đổi ảnh">
                    <div style="font-size: 13px; color: var(--text-secondary);">Bấm vào ảnh để thay đổi</div>
                    <input type="file" id="avatar-input" name="avatar" accept="image/png,image/jpeg,image/jpg"
                           style="display:none;" onchange="previewAvatar(this)">
                </div>

                <div class="input-group">
                    <label>Tên hiển thị</label>
                    <input type="text" name="display_name"
                           value="<?php echo htmlspecialchars($profile['display_name']); ?>"
                           placeholder="Nhập tên của bạn..." required maxlength="50">
                </div>

                <div class="input-group" style="margin-top: 16px;">
                    <label>Giao diện (Theme)</label>
                    <select name="theme_preference">
                        <option value="light"  <?php echo $current_theme === 'light'  ? 'selected' : ''; ?>>☀️  Giao diện Sáng</option>
                        <option value="dark"   <?php echo $current_theme === 'dark'   ? 'selected' : ''; ?>>🌙  Giao diện Tối (Dark Mode)</option>
                        <option value="xmas"   <?php echo $current_theme === 'xmas'   ? 'selected' : ''; ?>>🎄  Giáng Sinh (Đỏ rực)</option>
                        <option value="tet"    <?php echo $current_theme === 'tet'    ? 'selected' : ''; ?>>🧧  Tết Đoàn Viên (Vàng đỏ)</option>
                    </select>
                </div>

                <button type="submit" class="btn-primary" style="margin-top: 24px;">
                    <i class="fas fa-save" style="margin-right: 8px;"></i> Lưu thay đổi
                </button>
            </form>
        </div>
    </div>

    <script>
        // Preview ảnh trước khi upload
        function previewAvatar(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('avatar-preview').src = e.target.result;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
    </script>
</body>
</html>