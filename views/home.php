<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header("Location: ../index.php"); exit(); }

require_once __DIR__ . '/../config/database.php';
$conn = get_connection();
$current_user_id = $_SESSION['user_id'];

$stmt_me = $conn->prepare("SELECT display_name, avatar_url, theme_preference FROM user_profiles WHERE user_id = ?");
$stmt_me->bind_param("i", $current_user_id);
$stmt_me->execute();
$my_profile = $stmt_me->get_result()->fetch_assoc();
$stmt_me->close();
while ($conn->more_results() && $conn->next_result()) { $conn->use_result(); }

$current_theme = $my_profile['theme_preference'] ?? 'light';
$my_avatar = (empty($my_profile['avatar_url']) || $my_profile['avatar_url'] === 'default_avatar.png')
    ? "https://ui-avatars.com/api/?name=" . urlencode($my_profile['display_name']) . "&background=random&color=fff&size=128"
    : $my_profile['avatar_url'];

$sql_sidebar = "
    SELECT u.user_id, u.display_name, u.avatar_url, u.status,
        (SELECT m.content FROM messages m
         JOIN conversations c ON m.conversation_id = c.id
         JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
         JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
         WHERE c.type = 'single' ORDER BY m.id DESC LIMIT 1) as last_msg,
        (SELECT MAX(m.created_at) FROM messages m
         JOIN conversations c ON m.conversation_id = c.id
         JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
         JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
         WHERE c.type = 'single') as last_time,
        (SELECT COUNT(*) FROM messages m
         JOIN conversations c ON m.conversation_id = c.id
         JOIN participants p1 ON c.id = p1.conversation_id AND p1.user_id = ?
         JOIN participants p2 ON c.id = p2.conversation_id AND p2.user_id = u.user_id
         WHERE c.type = 'single' AND m.sender_id = u.user_id AND m.is_read = 0) as unread_count
    FROM user_profiles u WHERE u.user_id != ?
    ORDER BY last_time DESC, u.user_id ASC
";
$stmt_sidebar = $conn->prepare($sql_sidebar);
$stmt_sidebar->bind_param("iiii", $current_user_id, $current_user_id, $current_user_id, $current_user_id);
$stmt_sidebar->execute();
$other_users = $stmt_sidebar->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_sidebar->close();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VibeChat</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body data-theme="<?php echo htmlspecialchars($current_theme); ?>">
<div class="chat-container">

    <!-- ===== SIDEBAR ===== -->
    <div class="sidebar">
        <div class="sidebar-header">
            <a href="views/profile.php" style="text-decoration:none;color:inherit;flex:1;">
                <div class="user-profile" title="Cài đặt cá nhân">
                    <div class="avatar">
                        <img src="<?php echo $my_avatar; ?>" alt="Me">
                        <div class="status-dot online"></div>
                    </div>
                    <span class="user-name"><?php echo htmlspecialchars($my_profile['display_name']); ?></span>
                </div>
            </a>
            <div class="sidebar-actions">
                <a href="api/logout.php" title="Đăng xuất">
                    <i class="fas fa-sign-out-alt" style="color:#dc3545;"></i>
                </a>
            </div>
        </div>

        <div class="sidebar-search">
            <input type="text" id="search-input" placeholder="🔍  Tìm kiếm..." oninput="filterContacts(this.value)">
        </div>

        <div class="contact-list" id="contact-list">
            <?php foreach ($other_users as $u):
                $u_avatar = (empty($u['avatar_url']) || $u['avatar_url'] === 'default_avatar.png')
                    ? "https://ui-avatars.com/api/?name=" . urlencode($u['display_name']) . "&background=random&color=fff&size=128"
                    : $u['avatar_url'];
                $unread = (int)$u['unread_count'];
                $last_raw = $u['last_msg'] ?? '';
                $last_msg_display = mb_strlen($last_raw) > 35
                    ? htmlspecialchars(mb_substr($last_raw, 0, 35)) . '…'
                    : htmlspecialchars($last_raw ?: 'Bấm để bắt đầu chat...');
            ?>
            <div class="contact-item <?php echo $unread > 0 ? 'unread' : ''; ?>"
                 id="contact-<?php echo $u['user_id']; ?>"
                 data-uid="<?php echo $u['user_id']; ?>"
                 data-name="<?php echo strtolower(htmlspecialchars($u['display_name'])); ?>"
                 onclick="startChat(<?php echo $u['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($u['display_name'])); ?>', '<?php echo $u_avatar; ?>', this)">
                <div class="avatar">
                    <img src="<?php echo $u_avatar; ?>" alt="">
                    <div class="status-dot <?php echo $u['status'] === 'online' ? 'online' : ''; ?>"></div>
                </div>
                <div class="contact-info">
                    <div class="contact-name"><?php echo htmlspecialchars($u['display_name']); ?></div>
                    <div class="contact-last-msg"><?php echo $last_msg_display; ?></div>
                </div>
                <?php if ($unread > 0): ?>
                <div class="unread-badge"><?php echo $unread > 99 ? '99+' : $unread; ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ===== KHU VỰC CHAT ===== -->
    <div class="chat-area" id="chat-area">

        <div class="welcome-screen" id="welcome-screen">
            <div class="welcome-icon"><i class="fas fa-comments"></i></div>
            <h2>Chào mừng đến VibeChat!</h2>
            <p>Chọn một người bạn bên trái để bắt đầu trò chuyện.</p>
        </div>

        <div id="chat-panel" style="display:none;flex-direction:column;height:100%;">
            <div class="chat-header">
                <div class="chat-partner-info">
                    <div class="avatar" style="width:42px;height:42px;">
                        <img id="chat-partner-avatar" src="" alt="">
                        <div class="status-dot online"></div>
                    </div>
                    <div class="partner-details">
                        <span class="partner-name" id="chat-partner-name">—</span>
                        <!-- Typing indicator hiện ở đây -->
                        <span class="partner-status" id="partner-status-text">Đang hoạt động</span>
                    </div>
                </div>
                <div class="chat-header-actions">
                    <i class="fas fa-phone" title="Gọi thoại (sắp ra mắt)"></i>
                    <i class="fas fa-video" title="Gọi video (sắp ra mắt)"></i>
                </div>
            </div>

            <div class="chat-messages" id="chat-messages"></div>

            <!-- Input file ẩn -->
            <input type="file" id="file-input" accept="image/*,.pdf,.doc,.docx,.txt"
                   style="display:none" onchange="handleFileSelected(this)">

            <div class="chat-input-area">
                <!-- Nút đính kèm file -->
                <i class="fas fa-paperclip attach-btn" onclick="document.getElementById('file-input').click()" title="Gửi ảnh / file"></i>

                <!-- Emoji -->
                <i class="fas fa-smile emoji-btn" onclick="toggleEmojiPicker()" title="Emoji"></i>
                <div class="emoji-picker" id="emoji-picker">
                    <?php
                    $emojis = ['😀','😂','🥰','😎','🤔','😭','🥳','👍','❤️','🔥','💯','🎉','😅','🤣','😍','🙏','💪','✨','🤩','😤'];
                    foreach ($emojis as $e) echo "<span onclick=\"insertEmoji('$e')\">$e</span>";
                    ?>
                </div>

                <!-- Ô nhập text -->
                <input type="text" id="message-input" placeholder="Nhập tin nhắn..."
                       onkeypress="handleKeyPress(event)"
                       oninput="handleTypingInput()"
                       maxlength="2000" autocomplete="off">

                <!-- Nút mic giọng nói -->
                <i class="fas fa-microphone mic-btn" id="mic-btn" onclick="toggleVoice()" title="Nhập bằng giọng nói"></i>

                <!-- Nút gửi -->
                <div class="send-btn" onclick="sendMessage()">
                    <i class="fas fa-paper-plane"></i>
                </div>
            </div>

            <!-- Preview file trước khi gửi -->
            <div class="file-preview-bar" id="file-preview-bar" style="display:none;">
                <div class="file-preview-content" id="file-preview-content"></div>
                <button class="file-preview-cancel" onclick="cancelFile()">✕ Hủy</button>
            </div>
        </div>
    </div>
</div>

<script>
// ================================================================
//  BIẾN TOÀN CỤC
// ================================================================
let currentPartnerId = null;
let myId             = <?php echo (int)$current_user_id; ?>;
let msgInterval      = null;
let lastMsgCount     = 0;
const readSet        = new Set();

let typingTimer      = null;   // timeout reset trạng thái "đang gõ"
let isTyping         = false;  // tránh gửi set_typing liên tục
let pendingFile      = null;   // file đang chờ gửi

// ================================================================
//  SIDEBAR REALTIME
// ================================================================
function refreshSidebar() {
    fetch('api/sidebar_api.php')
        .then(r => r.json())
        .then(data => { if (data.status === 'success') updateSidebarDOM(data.users); })
        .catch(() => {});
}

function updateSidebarDOM(users) {
    const list      = document.getElementById('contact-list');
    const searchVal = (document.getElementById('search-input').value || '').toLowerCase();

    users.forEach(u => {
        let item = document.getElementById('contact-' + u.user_id);
        if (!item) { item = buildContactItem(u); list.appendChild(item); }

        const isOpen  = (currentPartnerId == u.user_id);
        const wasRead = readSet.has(u.user_id);
        if (wasRead && u.unread_count === 0) readSet.delete(u.user_id);
        if (wasRead && !isOpen && u.unread_count > 0) {
            const prevCount = parseInt(item.dataset.lastReadCount ?? '-1');
            if (prevCount !== -1 && u.unread_count > prevCount) readSet.delete(u.user_id);
        }
        const unread = (isOpen || readSet.has(u.user_id)) ? 0 : u.unread_count;

        // Preview last_msg — ảnh hiện icon thay vì path
        let preview = u.last_msg || 'Bấm để bắt đầu chat...';
        if (u.last_msg_type === 'image') preview = '🖼️ Hình ảnh';
        else if (u.last_msg_type === 'file') preview = '📎 File đính kèm';
        if (preview.length > 35) preview = preview.substring(0, 35) + '…';
        const msgEl = item.querySelector('.contact-last-msg');
        if (msgEl && msgEl.textContent !== preview) msgEl.textContent = preview;

        const dot = item.querySelector('.status-dot');
        if (dot) dot.className = 'status-dot' + (u.status === 'online' ? ' online' : '');

        let badge = item.querySelector('.unread-badge');
        if (unread > 0) {
            item.classList.add('unread');
            if (!badge) { badge = document.createElement('div'); badge.className = 'unread-badge'; item.appendChild(badge); }
            const label = unread > 99 ? '99+' : String(unread);
            if (badge.textContent !== label) badge.textContent = label;
        } else {
            item.classList.remove('unread');
            if (badge) badge.remove();
        }
        item.dataset.lastReadCount = String(u.unread_count);
        item.style.display = (!searchVal || u.display_name.toLowerCase().includes(searchVal)) ? 'flex' : 'none';
    });

    // Sắp xếp lại: mới nhất lên đầu
    users.forEach(u => { const item = document.getElementById('contact-' + u.user_id); if (item) list.appendChild(item); });
    const allItems = Array.from(list.querySelectorAll('.contact-item'));
    allItems.reverse().forEach(item => list.prepend(item));
}

function buildContactItem(u) {
    const div = document.createElement('div');
    div.className = 'contact-item';
    div.id = 'contact-' + u.user_id;
    div.dataset.uid  = u.user_id;
    div.dataset.name = u.display_name.toLowerCase();
    div.onclick = () => startChat(u.user_id, u.display_name, u.avatar_src, div);
    div.innerHTML = `
        <div class="avatar">
            <img src="${esc(u.avatar_src)}" alt="${esc(u.display_name)}">
            <div class="status-dot${u.status === 'online' ? ' online' : ''}"></div>
        </div>
        <div class="contact-info">
            <div class="contact-name">${esc(u.display_name)}</div>
            <div class="contact-last-msg">Bấm để bắt đầu chat...</div>
        </div>`;
    return div;
}

// ================================================================
//  CHAT — MỞ CUỘC TRÒ CHUYỆN
// ================================================================
function startChat(partnerId, partnerName, partnerAvatar, element) {
    currentPartnerId = partnerId;
    lastMsgCount     = 0;

    document.getElementById('welcome-screen').style.display = 'none';
    const panel = document.getElementById('chat-panel');
    panel.style.display       = 'flex';
    panel.style.flexDirection = 'column';
    panel.style.height        = '100%';

    document.getElementById('chat-partner-name').innerText = partnerName;
    document.getElementById('chat-partner-avatar').src     = partnerAvatar || '';
    document.getElementById('chat-messages').innerHTML     = '';
    document.getElementById('partner-status-text').textContent = 'Đang hoạt động';

    document.querySelectorAll('.contact-item').forEach(i => i.classList.remove('active'));
    if (element) {
        element.classList.add('active');
        element.classList.remove('unread');
        const badge = element.querySelector('.unread-badge');
        if (badge) badge.remove();
    }

    postApi({ partner_id: partnerId, action: 'mark_read' });
    readSet.add(partnerId);

    if (msgInterval) clearInterval(msgInterval);
    fetchMessages();
    msgInterval = setInterval(() => { fetchMessages(); checkTyping(); }, 1000);
}

// ================================================================
//  FETCH TIN NHẮN
// ================================================================
function fetchMessages() {
    if (!currentPartnerId) return;
    postApi({ partner_id: currentPartnerId, action: 'fetch' })
        .then(data => {
            if (data.status !== 'success') return;
            if (data.messages.length === lastMsgCount) return;
            lastMsgCount = data.messages.length;

            let html = '';
            data.messages.forEach(msg => {
                const type = (msg.sender_id == myId) ? 'sent' : 'received';
                html += buildMessageHTML(msg, type);
            });

            const box = document.getElementById('chat-messages');
            const wasBottom = box.scrollHeight - box.scrollTop <= box.clientHeight + 80;
            box.innerHTML = html;
            if (wasBottom) box.scrollTop = box.scrollHeight;

            // Click ảnh để xem full
            box.querySelectorAll('.msg-image').forEach(img => {
                img.onclick = () => openImageViewer(img.src);
            });
        });
}

function buildMessageHTML(msg, type) {
    const mtype = msg.message_type || 'text';

    if (mtype === 'image') {
        return `<div class="message ${type}">
                    <img class="msg-image" src="${esc(msg.content)}" alt="ảnh" loading="lazy">
                    <div class="msg-time">${msg.time}</div>
                </div>`;
    }

    if (mtype === 'file') {
        const fileName = msg.content.split('/').pop();
        return `<div class="message ${type}">
                    <div class="msg-content msg-file">
                        <i class="fas fa-file-alt"></i>
                        <a href="${esc(msg.content)}" target="_blank" rel="noopener">${esc(fileName)}</a>
                    </div>
                    <div class="msg-time">${msg.time}</div>
                </div>`;
    }

    // text thường
    return `<div class="message ${type}">
                <div class="msg-content">${esc(msg.content)}</div>
                <div class="msg-time">${msg.time}</div>
            </div>`;
}

// ================================================================
//  GỬI TIN NHẮN VĂN BẢN
// ================================================================
function sendMessage() {
    // Nếu đang có file chờ → gửi file thay vì text
    if (pendingFile) { sendFile(); return; }

    const input   = document.getElementById('message-input');
    const content = input.value.trim();
    if (!content || !currentPartnerId) return;
    input.value = '';
    stopTypingSignal();

    postApi({ partner_id: currentPartnerId, action: 'send', content })
        .then(data => {
            if (data.status === 'success') { lastMsgCount = 0; fetchMessages(); }
        });
}

function handleKeyPress(e) { if (e.key === 'Enter' && !e.shiftKey) sendMessage(); }

// ================================================================
//  TYPING INDICATOR
// ================================================================
function handleTypingInput() {
    if (!currentPartnerId) return;

    // Gửi set_typing một lần khi bắt đầu gõ
    if (!isTyping) {
        isTyping = true;
        postApi({ partner_id: currentPartnerId, action: 'set_typing' });
    }

    // Reset timer: nếu sau 2.5s không gõ thêm → dừng
    clearTimeout(typingTimer);
    typingTimer = setTimeout(stopTypingSignal, 2500);
}

function stopTypingSignal() {
    if (!isTyping) return;
    isTyping = false;
    clearTimeout(typingTimer);
    if (currentPartnerId) postApi({ partner_id: currentPartnerId, action: 'stop_typing' });
}

function checkTyping() {
    if (!currentPartnerId) return;
    postApi({ partner_id: currentPartnerId, action: 'get_typing' })
        .then(data => {
            const el = document.getElementById('partner-status-text');
            if (!el) return;
            if (data.is_typing) {
                el.innerHTML = '<span class="typing-indicator"><span></span><span></span><span></span></span> Đang soạn tin...';
                el.classList.add('is-typing');
            } else {
                el.textContent = 'Đang hoạt động';
                el.classList.remove('is-typing');
            }
        });
}

// ================================================================
//  NHẬP BẰNG GIỌNG NÓI (Web Speech API)
// ================================================================
let recognition = null;
let isListening = false;

function toggleVoice() {
    if (!('webkitSpeechRecognition' in window) && !('SpeechRecognition' in window)) {
        alert('Trình duyệt của bạn không hỗ trợ nhập giọng nói.\nVui lòng dùng Chrome hoặc Edge.');
        return;
    }

    if (isListening) {
        stopVoice();
        return;
    }

    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    recognition = new SpeechRecognition();
    recognition.lang = 'vi-VN';        // tiếng Việt
    recognition.continuous = true;     // ghi liên tục
    recognition.interimResults = true; // kết quả tạm thời (chưa xong câu)

    const micBtn = document.getElementById('mic-btn');
    const input  = document.getElementById('message-input');

    recognition.onstart = () => {
        isListening = true;
        micBtn.classList.add('mic-active');
        micBtn.title = 'Đang nghe... (bấm để dừng)';
    };

    recognition.onresult = (event) => {
        let interim = '';
        let final   = '';
        for (let i = event.resultIndex; i < event.results.length; i++) {
            const t = event.results[i][0].transcript;
            if (event.results[i].isFinal) final += t;
            else interim += t;
        }
        // Hiện kết quả tạm thời nhạt màu, kết quả cuối thêm vào input
        if (final) input.value += final;
        // Dùng placeholder để hiện interim (không làm bẩn value)
        input.placeholder = interim ? `🎤 ${interim}` : 'Nhập tin nhắn...';
    };

    recognition.onerror = (event) => {
        console.warn('Speech error:', event.error);
        stopVoice();
    };

    recognition.onend = () => stopVoice();

    recognition.start();
}

function stopVoice() {
    isListening = false;
    const micBtn = document.getElementById('mic-btn');
    micBtn.classList.remove('mic-active');
    micBtn.title = 'Nhập bằng giọng nói';
    document.getElementById('message-input').placeholder = 'Nhập tin nhắn...';
    if (recognition) { try { recognition.stop(); } catch(e){} recognition = null; }
}

// ================================================================
//  GỬI ẢNH / FILE
// ================================================================
function handleFileSelected(input) {
    if (!input.files || !input.files[0]) return;
    pendingFile = input.files[0];

    const bar     = document.getElementById('file-preview-bar');
    const content = document.getElementById('file-preview-content');
    bar.style.display = 'flex';

    if (pendingFile.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            content.innerHTML = `<img src="${e.target.result}" alt="preview" style="max-height:80px;border-radius:8px;"> <span>${esc(pendingFile.name)}</span>`;
        };
        reader.readAsDataURL(pendingFile);
    } else {
        content.innerHTML = `<i class="fas fa-file-alt" style="font-size:24px;color:var(--accent-color);"></i> <span>${esc(pendingFile.name)}</span>`;
    }
}

function cancelFile() {
    pendingFile = null;
    document.getElementById('file-input').value = '';
    document.getElementById('file-preview-bar').style.display = 'none';
    document.getElementById('file-preview-content').innerHTML = '';
}

function sendFile() {
    if (!pendingFile || !currentPartnerId) return;

    const fd = new FormData();
    fd.append('partner_id', currentPartnerId);
    fd.append('action', 'send_image');
    fd.append('file', pendingFile);

    // Hiện loading
    const sendBtn = document.querySelector('.send-btn i');
    sendBtn.className = 'fas fa-spinner fa-spin';

    fetch('api/chat_api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            sendBtn.className = 'fas fa-paper-plane';
            if (data.status === 'success') {
                cancelFile();
                lastMsgCount = 0;
                fetchMessages();
            } else {
                alert('Gửi file thất bại: ' + (data.msg || 'Lỗi không xác định'));
            }
        })
        .catch(() => { sendBtn.className = 'fas fa-paper-plane'; });
}

// ================================================================
//  IMAGE VIEWER (click ảnh để xem full)
// ================================================================
function openImageViewer(src) {
    const overlay = document.createElement('div');
    overlay.className = 'image-overlay';
    overlay.innerHTML = `<div class="image-overlay-inner">
        <img src="${src}" alt="full">
        <button onclick="this.closest('.image-overlay').remove()">✕</button>
    </div>`;
    overlay.onclick = e => { if (e.target === overlay) overlay.remove(); };
    document.body.appendChild(overlay);
}

// ================================================================
//  HELPERS
// ================================================================
function postApi(obj) {
    const fd = new FormData();
    for (const [k, v] of Object.entries(obj)) fd.append(k, v);
    return fetch('api/chat_api.php', { method: 'POST', body: fd }).then(r => r.json());
}

function esc(str) {
    return String(str ?? '')
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function filterContacts(query) {
    document.querySelectorAll('.contact-item').forEach(item => {
        item.style.display = (item.dataset.name || '').includes(query.toLowerCase()) ? 'flex' : 'none';
    });
}

// Emoji
function toggleEmojiPicker() { document.getElementById('emoji-picker').classList.toggle('open'); }
function insertEmoji(emoji) {
    document.getElementById('message-input').value += emoji;
    document.getElementById('message-input').focus();
    document.getElementById('emoji-picker').classList.remove('open');
}
document.addEventListener('click', e => {
    if (!e.target.closest('.emoji-btn') && !e.target.closest('.emoji-picker'))
        document.getElementById('emoji-picker').classList.remove('open');
});

// Dừng typing khi rời trang
window.addEventListener('beforeunload', stopTypingSignal);

// ================================================================
//  KHỞI ĐỘNG
// ================================================================
setInterval(refreshSidebar, 1000);
</script>
</body>
</html>