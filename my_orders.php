<?php
/**
 * 买家订单中心：查看订单，确认收货，评价
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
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

// 确保 reviews 表存在
$conn->query("CREATE TABLE IF NOT EXISTS reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT NOT NULL,
  content TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品评价';");

// 处理操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';
  $orderId = (int)($_POST['order_id'] ?? 0);
  if ($action === 'confirm' && $orderId > 0) {
    $stmt = $conn->prepare("UPDATE orders SET status='completed', updated_at=NOW() WHERE id=? AND buyer_id=? AND status='shipped'");
    $stmt->bind_param('ii', $orderId, $uid);
    $stmt->execute();
    $stmt->close();
    $conn->query("UPDATE order_sellers SET status='completed', updated_at=NOW() WHERE order_id={$orderId} AND status IN ('shipped','delivered')");
  }
    if ($action === 'review') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $content = trim($_POST['content'] ?? '');
        // 仅已完成订单可评价
        $sqlChk = "SELECT 1 FROM order_details od JOIN orders o ON od.order_id=o.id WHERE o.id=? AND o.buyer_id=? AND o.status='completed' AND od.product_id=? LIMIT 1";
        $stmtC = $conn->prepare($sqlChk);
        $stmtC->bind_param('iii', $orderId, $uid, $productId);
        $stmtC->execute();
        $ok = $stmtC->get_result()->num_rows > 0;
        $stmtC->close();
        if ($ok) {
            $stmtR = $conn->prepare("INSERT INTO reviews (order_id, product_id, user_id, rating, content) VALUES (?,?,?,?,?)");
            $stmtR->bind_param('iiiis', $orderId, $productId, $uid, $rating, $content);
            $stmtR->execute();
            $stmtR->close();
        }
    }
    header('Location: my_orders.php');
    exit;
}

// 查询用户订单
$sql = "SELECT o.id, o.total_amount, o.status, o.created_at, o.shipping_address
        FROM orders o WHERE o.buyer_id = ? ORDER BY o.created_at DESC";
$stmt = $conn->prepare($sql);
if (!$stmt) die('准备订单查询语句失败：' . $conn->error);
$stmt->bind_param('i', $uid);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// 超时未支付自动取消（30分钟）
foreach ($orders as &$ord) {
  $createdTs = strtotime($ord['created_at'] ?? '');
  if ($ord['status'] === 'pending' && $createdTs && (time() - $createdTs > 30 * 60)) {
    $conn->query("UPDATE orders SET status='cancelled', updated_at=NOW() WHERE id={$ord['id']} AND status='pending'");
    $conn->query("UPDATE order_sellers SET status='cancelled', updated_at=NOW() WHERE order_id={$ord['id']} AND status='pending'");
    $ord['status'] = 'cancelled';
  }
}
unset($ord);

// 查询订单详情
$orderDetails = [];
$subOrders = [];
if (!empty($orders)) {
  $ids = array_map('intval', array_column($orders, 'id'));
  $idList = implode(',', $ids);

  $sqlD = "SELECT od.order_id, od.product_id, od.quantity, od.unit_price, p.name
       FROM order_details od JOIN products p ON od.product_id = p.id
       WHERE od.order_id IN ($idList)";
  $resD = $conn->query($sqlD);
  if ($resD) {
    while ($r = $resD->fetch_assoc()) {
      $orderDetails[$r['order_id']][] = $r;
    }
    $resD->close();
  }

  // 子单状态
  $sqlSub = "SELECT os.order_id, os.seller_id, os.status, os.tracking_no, u.username AS seller_name
         FROM order_sellers os JOIN users u ON os.seller_id=u.id
         WHERE os.order_id IN ($idList)";
  $resS = $conn->query($sqlSub);
  if ($resS) {
    while ($r = $resS->fetch_assoc()) {
      $subOrders[$r['order_id']][] = $r;
    }
    $resS->close();
  }
}

// 已评价标记
$reviewed = [];
$resRv = $conn->query("SELECT order_id, product_id FROM reviews WHERE user_id = {$uid}");
if ($resRv) {
    while ($r = $resRv->fetch_assoc()) {
        $reviewed[$r['order_id'] . '-' . $r['product_id']] = true;
    }
    $resRv->close();
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>我的订单 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar('my'); ?>

<div class="container py-4">
  <h3 class="mb-3">我的订单</h3>
  <div class="accordion" id="ordersAcc">
    <?php if (empty($orders)): ?>
      <div class="alert alert-info">暂无订单，去<a href="index.php">逛逛</a>吧。</div>
    <?php else: ?>
      <?php foreach ($orders as $idx => $o): ?>
        <div class="accordion-item">
          <h2 class="accordion-header" id="heading-<?php echo $idx; ?>">
            <button class="accordion-button <?php echo $idx ? 'collapsed' : ''; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-<?php echo $idx; ?>">
              订单 #<?php echo (int)$o['id']; ?> | 状态：<?php echo htmlspecialchars($o['status']); ?> | 金额：¥<?php echo number_format((float)$o['total_amount'],2); ?> | 下单时间：<?php echo htmlspecialchars($o['created_at']); ?>
            </button>
          </h2>
          <div id="collapse-<?php echo $idx; ?>" class="accordion-collapse collapse <?php echo $idx ? '' : 'show'; ?>" data-bs-parent="#ordersAcc">
            <div class="accordion-body">
              <p class="text-muted mb-2">收货地址：<?php echo htmlspecialchars($o['shipping_address']); ?></p>
              <?php if (!empty($subOrders[$o['id']])): ?>
                <div class="mb-3">
                  <strong>子订单状态：</strong>
                  <ul class="list-group list-group-flush">
                    <?php foreach ($subOrders[$o['id']] as $sub): ?>
                      <li class="list-group-item px-0 d-flex justify-content-between align-items-start">
                        <div>
                          <div class="fw-semibold">卖家：<?php echo htmlspecialchars($sub['seller_name']); ?></div>
                          <div class="text-muted small">状态：<?php echo htmlspecialchars($sub['status']); ?><?php if ($sub['tracking_no']): ?> | 运单：<?php echo htmlspecialchars($sub['tracking_no']); ?><?php endif; ?></div>
                        </div>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>
              <table class="table align-middle">
                <thead><tr><th>商品</th><th class="text-end">单价</th><th class="text-end">数量</th><th class="text-end">小计</th><th class="text-center">评价</th></tr></thead>
                <tbody>
                  <?php foreach ($orderDetails[$o['id']] ?? [] as $d): ?>
                    <tr>
                      <td><?php echo htmlspecialchars($d['name']); ?></td>
                      <td class="text-end">¥<?php echo number_format((float)$d['unit_price'],2); ?></td>
                      <td class="text-end"><?php echo (int)$d['quantity']; ?></td>
                      <td class="text-end">¥<?php echo number_format((float)$d['unit_price']*$d['quantity'],2); ?></td>
                      <td class="text-center">
                        <?php $key = $o['id'].'-'.$d['product_id']; ?>
                        <?php if ($o['status']==='completed' && empty($reviewed[$key])): ?>
                          <form method="post" action="my_orders.php" class="d-inline">
                            <input type="hidden" name="action" value="review">
                            <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                            <input type="hidden" name="product_id" value="<?php echo (int)$d['product_id']; ?>">
                            <input type="number" name="rating" min="1" max="5" value="5" class="form-control form-control-sm d-inline" style="width:70px;">
                            <input type="text" name="content" class="form-control form-control-sm d-inline" style="width:160px;" placeholder="评价内容">
                            <button class="btn btn-sm btn-outline-primary" type="submit">提交</button>
                          </form>
                        <?php elseif (!empty($reviewed[$key])): ?>
                          <span class="text-success">已评价</span>
                        <?php else: ?>
                          <span class="text-muted">完成后可评价</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>

              <?php if ($o['status'] === 'shipped'): ?>
                <form method="post" action="my_orders.php">
                  <input type="hidden" name="action" value="confirm">
                  <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                  <button class="btn btn-success" type="submit">确认收货</button>
                </form>
              <?php elseif ($o['status'] === 'completed'): ?>
                <div class="alert alert-success mb-0">已完成</div>
              <?php else: ?>
                <div class="alert alert-secondary mb-0">当前状态：<?php echo htmlspecialchars($o['status']); ?></div>
              <?php endif; ?>
              <a class="btn btn-outline-warning mt-2" href="complaints.php?order_id=<?php echo (int)$o['id']; ?>">对此订单投诉</a>

            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
