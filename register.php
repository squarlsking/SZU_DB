<?php
/**
 * 注册页面：普通用户可自由注册（角色：buyer）
 * 演示安全性：密码直接存入 password_hash 字段（示例），生产应使用 password_hash()
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $password = trim($_POST['password'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $phone = trim($_POST['phone'] ?? '');

  if ($username === '' || $password === '') {
    $error = '请填写用户名与密码';
  } else {
    // 检查是否重名
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res && $res->num_rows > 0;
    $stmt->close();

    if ($exists) {
      $error = '该用户名已存在';
    } else {
      $role = 'buyer';
      $status = 'active';
      $hash = password_hash($password, PASSWORD_DEFAULT);
      $stmt2 = $conn->prepare('INSERT INTO users (username, password_hash, email, phone, role, status, created_at) VALUES (?,?,?,?,?,?,NOW())');
      $stmt2->bind_param('ssssss', $username, $hash, $email, $phone, $role, $status);
      if ($stmt2->execute()) {
        $success = '注册成功，请前往登录';
      } else {
        $error = '注册失败：' . $stmt2->error;
      }
      $stmt2->close();
    }
  }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>注册 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-5" style="max-width: 600px;">
  <div class="card">
    <div class="card-body">
      <h3 class="card-title mb-4">注册新用户</h3>
      <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
      <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
      <form method="post" action="register.php">
        <div class="mb-3">
          <label class="form-label">用户名</label>
          <input type="text" name="username" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label">密码</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label">邮箱</label>
          <input type="email" name="email" class="form-control">
        </div>
        <div class="mb-3">
          <label class="form-label">手机号</label>
          <input type="text" name="phone" class="form-control">
        </div>
        <div class="d-grid">
          <button class="btn btn-primary" type="submit">注册</button>
        </div>
      </form>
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
