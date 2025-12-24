<?php
/**
 * 模拟支付页：展示订单信息，点击“我已支付”将订单状态改为 paid
 */
session_start();
require_once __DIR__ . '/config/db.php';
$conn = get_db_connection();

// 确保子单表存在
$conn->query("CREATE TABLE IF NOT EXISTS order_sellers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  seller_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','paid','shipped','delivered','cancelled','completed') NOT NULL DEFAULT 'pending',
  tracking_no VARCHAR(100) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_os_order FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_os_seller FOREIGN KEY(seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='按卖家拆分的子订单';");

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$uid = (int)$_SESSION['user_id'];
$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($orderId <= 0) die('缺少订单ID');

// 读取订单并校验归属
$stmt = $conn->prepare("SELECT o.id, o.buyer_id, o.total_amount, o.status, o.created_at FROM orders o WHERE o.id = ?");
$stmt->bind_param('i', $orderId);
$stmt->execute();
$res = $stmt->get_result();
$order = $res ? $res->fetch_assoc() : null;
$stmt->close();
if (!$order) die('订单不存在');
if ($order['buyer_id'] != $uid) die('无权查看该订单');

$createdTs = strtotime($order['created_at'] ?? '');
$isExpired = ($order['status'] === 'pending' && $createdTs && (time() - $createdTs > 30 * 60));
if ($isExpired) {
  $conn->query("UPDATE orders SET status='cancelled', updated_at=NOW() WHERE id={$orderId} AND status='pending'");
  $conn->query("UPDATE order_sellers SET status='cancelled', updated_at=NOW() WHERE order_id={$orderId} AND status='pending'");
  $stmt = $conn->prepare("SELECT o.id, o.buyer_id, o.total_amount, o.status, o.created_at FROM orders o WHERE o.id = ?");
  $stmt->bind_param('i', $orderId);
  $stmt->execute();
  $res = $stmt->get_result();
  $order = $res ? $res->fetch_assoc() : $order;
  $stmt->close();
}

// 支付动作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? 'pay';
  if ($order['status'] === 'pending') {
    if ($action === 'cancel') {
      $conn->query("UPDATE orders SET status='cancelled', updated_at=NOW() WHERE id={$orderId} AND buyer_id={$uid} AND status='pending'");
      $conn->query("UPDATE order_sellers SET status='cancelled', updated_at=NOW() WHERE order_id={$orderId} AND status='pending'");
      header('Location: my_orders.php');
      exit;
    }
    if ($isExpired) {
      header('Location: payment.php?order_id=' . $orderId);
      exit;
    }
    $conn->begin_transaction();
    $stmtU = $conn->prepare("UPDATE orders SET status='paid', updated_at=NOW() WHERE id=? AND buyer_id=? AND status='pending'");
    $stmtU->bind_param('ii', $orderId, $uid);
    $stmtU->execute();
    $stmtU->close();
    $conn->query("UPDATE order_sellers SET status='paid', updated_at=NOW() WHERE order_id={$orderId}");
    $conn->commit();
    header('Location: my_orders.php');
    exit;
  }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>模拟支付 - 特色时令商店</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #f7f7f9; }
    .qr { width: 220px; height: 220px; object-fit: cover; }
  </style>
</head>
<body>
<div class="container py-5" style="max-width: 720px;">
  <div class="card shadow-sm">
    <div class="card-body text-center">
      <h3 class="mb-3">模拟支付</h3>
      <p class="text-muted">订单编号：<?php echo $orderId; ?> | 下单时间：<?php echo htmlspecialchars($order['created_at']); ?></p>
      <h4 class="text-danger mb-4">需支付：¥<?php echo number_format((float)$order['total_amount'], 2); ?></h4>
      <div class="qr mb-3 bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="width:220px;height:220px;margin:0 auto;font-size:1rem;">模拟支付</div>
      <p class="text-muted small">订单号: PAY-<?php echo $orderId; ?></p>
      <?php if ($order['status'] === 'pending'): ?>
        <?php if ($isExpired): ?>
          <div class="alert alert-warning">支付已超时，订单已自动取消。</div>
          <a class="btn btn-outline-primary" href="my_orders.php">返回订单</a>
        <?php else: ?>
          <form method="post" action="payment.php?order_id=<?php echo $orderId; ?>" class="d-flex justify-content-center gap-2">
            <button class="btn btn-success btn-lg" name="action" value="pay" type="submit">我已支付</button>
            <button class="btn btn-outline-danger" name="action" value="cancel" type="submit">取消订单</button>
          </form>
          <div class="text-muted small mt-2">支付时限 30 分钟，超时将自动取消。</div>
        <?php endif; ?>
      <?php else: ?>
        <div class="alert alert-success mt-3">订单状态：<?php echo htmlspecialchars($order['status']); ?>，无需重复支付。</div>
        <a class="btn btn-outline-primary" href="my_orders.php">查看我的订单</a>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
<?php close_db_connection($conn); ?>
