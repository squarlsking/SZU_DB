<?php
/**
 * 简单登录页面（示例）：
 * - 使用用户名 + 密码登录
 * - 为演示，密码与 users.password_hash 字段匹配即通过（实际应使用安全哈希验证）
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

// 登出操作
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
  // 清空会话数据
  $_SESSION = [];
  // 同时清除会话 Cookie，确保彻底退出
  if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
  }
  session_destroy();
  // 退出后跳转到首页，更符合用户预期
  header('Location: index.php');
  exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $password = trim($_POST['password'] ?? '');

  if ($username === '' || $password === '') {
    $error = '请输入用户名和密码';
  } else {
    $stmt = $conn->prepare('SELECT id, username, role, password_hash FROM users WHERE username = ? LIMIT 1');
    if (!$stmt) die('准备登录语句失败：' . $conn->error);
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$user) {
      $error = '用户不存在';
    } else {
      // 检查账户状态（可选字段）
      $stmtStatus = $conn->query("SELECT account_status FROM users WHERE id={$user['id']}");
      $statusRow = $stmtStatus ? $stmtStatus->fetch_assoc() : null;
      if ($statusRow && isset($statusRow['account_status']) && $statusRow['account_status'] === 'frozen') {
        $error = '账号已被冻结，请联系管理员';
      } else {
        $hash = $user['password_hash'];
        $ok = password_verify($password, $hash);
        if (!$ok && $password === $hash) {
          // 兼容旧的明文，登录成功后升级为 hash
          $ok = true;
          $newHash = password_hash($password, PASSWORD_DEFAULT);
          $upd = $conn->prepare('UPDATE users SET password_hash=? WHERE id=?');
          $upd->bind_param('si', $newHash, $user['id']);
          $upd->execute();
          $upd->close();
        }
        if ($ok) {
          $_SESSION['user_id'] = (int)$user['id'];
          $_SESSION['username'] = $user['username'];
          $_SESSION['role'] = $user['role'];
          header('Location: index.php');
          exit;
        } else {
          $error = '密码错误';
        }
      }
      if ($stmtStatus) $stmtStatus->close();
    }
  }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>登录 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: linear-gradient(135deg, #f7f7f9 0%, #e9ecef 100%); }
    .card { border: none; box-shadow: 0 0.5rem 1rem rgba(0,0,0,.08); }
  </style>
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-5" style="max-width: 520px;">
  <div class="card">
    <div class="card-body">
      <h3 class="card-title mb-4">登录</h3>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>
      <form method="post" action="login.php">
        <div class="mb-3">
          <label class="form-label">用户名</label>
          <input type="text" name="username" class="form-control" placeholder="请输入用户名" required>
        </div>
        <div class="mb-3">
          <label class="form-label">密码</label>
          <input type="password" name="password" class="form-control" placeholder="请输入密码" required>
        </div>
        <div class="d-grid">
          <button class="btn btn-primary" type="submit">登录</button>
        </div>
      </form>
      <div class="mt-3 text-end">
        <a class="text-muted" href="login.php?action=logout">退出登录</a>
      </div>
    </div>
  </div>
</div>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
