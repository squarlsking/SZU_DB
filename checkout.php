<?php
/**
 * 结算页：生成订单 + 订单详情，使用事务
 * 流程：展示购物车 -> 填写收货地址 -> 提交后创建 orders 与 order_details，并扣减库存
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$buyerId = (int)$_SESSION['user_id'];

// 确保 orders 表有 shipping_address 字段，并包含 completed 状态
$checkCol = $conn->query("SHOW COLUMNS FROM orders LIKE 'shipping_address'");
if ($checkCol && $checkCol->num_rows === 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN shipping_address TEXT NULL COMMENT '收货地址' AFTER payment_method");
}
if ($checkCol) $checkCol->close();
$conn->query("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','paid','shipped','delivered','cancelled','completed') NOT NULL DEFAULT 'pending'");
// 子单（按卖家拆单）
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
// 地址簿
$conn->query("CREATE TABLE IF NOT EXISTS addresses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(100) NULL,
  detail TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_addr_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户地址簿';");

// 读取地址簿
$addrList = [];
$stmtAddr = $conn->prepare("SELECT id, label, detail FROM addresses WHERE user_id = ? ORDER BY created_at DESC");
$stmtAddr->bind_param('i', $buyerId);
$stmtAddr->execute();
$resAddr = $stmtAddr->get_result();
if ($resAddr) $addrList = $resAddr->fetch_all(MYSQLI_ASSOC);
$stmtAddr->close();

// 获取购物车数据
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = ['items' => []];
$itemIds = array_keys($_SESSION['cart']['items']);
$cartItems = [];
$total = 0.0;

if (!empty($itemIds)) {
  $idList = implode(',', array_map('intval', $itemIds));
  $sql = "SELECT id, name, price, stock, seller_id FROM products WHERE id IN ($idList) AND status='active'";
  $res = $conn->query($sql);
  if ($res) {
    while ($row = $res->fetch_assoc()) {
      $pid = (int)$row['id'];
      $qty = (int)($_SESSION['cart']['items'][$pid] ?? 0);
      if ($qty <= 0) continue;
      $row['quantity'] = $qty;
      $row['line_total'] = $qty * (float)$row['price'];
      $cartItems[$pid] = $row;
      $total += $row['line_total'];
    }
    $res->close();
  }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $address = '';
  $selectedAddrId = (int)($_POST['address_id'] ?? 0);
  $newAddr = trim($_POST['address_new'] ?? '');
  if ($selectedAddrId > 0) {
    $stmtOne = $conn->prepare("SELECT detail FROM addresses WHERE id=? AND user_id=?");
    $stmtOne->bind_param('ii', $selectedAddrId, $buyerId);
    $stmtOne->execute();
    $resOne = $stmtOne->get_result();
    $rowOne = $resOne ? $resOne->fetch_assoc() : null;
    $stmtOne->close();
    $address = $rowOne['detail'] ?? '';
  }
  if ($address === '' && $newAddr !== '') {
    // 保存新地址
    $stmtNew = $conn->prepare("INSERT INTO addresses (user_id, label, detail) VALUES (?,?,?)");
    $label = '默认地址';
    $stmtNew->bind_param('iss', $buyerId, $label, $newAddr);
    $stmtNew->execute();
    $stmtNew->close();
    $address = $newAddr;
  }

  if ($address === '') {
    $error = '请选择或填写收货地址';
    } elseif (empty($cartItems)) {
        $error = '购物车为空，无法结算';
    } else {
        try {
            $conn->begin_transaction();

            // 插入订单
            $status = 'pending';
            $payment_method = 'simulate';
            $stmtO = $conn->prepare("INSERT INTO orders (buyer_id, cart_id, total_amount, status, payment_method, shipping_address, created_at) VALUES (?, NULL, 0.00, ?, ?, ?, NOW())");
            if (!$stmtO) throw new Exception('准备订单语句失败：' . $conn->error);
            $stmtO->bind_param('isss', $buyerId, $status, $payment_method, $address);
            if (!$stmtO->execute()) throw new Exception('创建订单失败：' . $stmtO->error);
            $orderId = $stmtO->insert_id;
            $stmtO->close();

            // 插入订单详情并扣减库存
            $sellerMap = [];
            foreach ($cartItems as $item) {
                if ($item['stock'] < $item['quantity']) {
                    throw new Exception('库存不足：' . $item['name']);
                }
                $stmtD = $conn->prepare("INSERT INTO order_details (order_id, product_id, seller_id, quantity, unit_price, created_at) VALUES (?,?,?,?,?,NOW())");
                if (!$stmtD) throw new Exception('准备订单详情语句失败：' . $conn->error);
                $stmtD->bind_param('iiiid', $orderId, $item['id'], $item['seller_id'], $item['quantity'], $item['price']);
                if (!$stmtD->execute()) throw new Exception('写入订单详情失败：' . $stmtD->error);
                $stmtD->close();
              $sellerMap[$item['seller_id']] = true;

                // 扣减库存
                $stmtU = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                if (!$stmtU) throw new Exception('准备库存更新语句失败：' . $conn->error);
                $stmtU->bind_param('iii', $item['quantity'], $item['id'], $item['quantity']);
                if (!$stmtU->execute() || $stmtU->affected_rows === 0) {
                    throw new Exception('扣减库存失败：' . $item['name']);
                }
                $stmtU->close();
            }

            // 计算总额
            $stmtTotal = $conn->prepare("CALL proc_calc_total(?, @p_total)");
            if (!$stmtTotal) throw new Exception('准备计算总额语句失败：' . $conn->error);
            $stmtTotal->bind_param('i', $orderId);
            $stmtTotal->execute();
            $stmtTotal->close();
            $resTotal = $conn->query("SELECT @p_total AS total");
            $rowTotal = $resTotal ? $resTotal->fetch_assoc() : ['total' => $total];
            $totalAmount = (float)$rowTotal['total'];
            $resTotal && $resTotal->close();

            // 确认写回总额（双保险）
            $stmtUpd = $conn->prepare("UPDATE orders SET total_amount = ? WHERE id = ?");
            if (!$stmtUpd) throw new Exception('准备更新总额语句失败：' . $conn->error);
            $stmtUpd->bind_param('di', $totalAmount, $orderId);
            $stmtUpd->execute();
            $stmtUpd->close();

            // 创建子单（每个卖家一条）
            foreach (array_keys($sellerMap) as $sid) {
              $stmtOs = $conn->prepare("INSERT INTO order_sellers (order_id, seller_id, status) VALUES (?,?, 'pending')");
              if (!$stmtOs) throw new Exception('准备子订单语句失败：' . $conn->error);
              $stmtOs->bind_param('ii', $orderId, $sid);
              $stmtOs->execute();
              $stmtOs->close();
            }

            $conn->commit();

            // 清空购物车
            $_SESSION['cart'] = ['items' => []];
            header('Location: payment.php?order_id=' . $orderId);
            exit;
        } catch (Exception $ex) {
            $conn->rollback();
            $error = $ex->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>结算 - 特色时令商店</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php render_navbar('cart'); ?>
<div class="container py-4">
  <h3 class="mb-3">订单结算</h3>
  <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
  <?php if (empty($cartItems)): ?>
    <div class="alert alert-info">购物车为空，去<a href="index.php">选购</a>吧。</div>
  <?php else: ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card shadow-sm">
          <div class="card-body">
            <h5 class="card-title">确认商品</h5>
            <ul class="list-group list-group-flush">
              <?php foreach ($cartItems as $item): ?>
              <li class="list-group-item d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-semibold"><?php echo htmlspecialchars($item['name']); ?></div>
                  <small class="text-muted">单价 ¥<?php echo number_format((float)$item['price'], 2); ?> × 数量 <?php echo (int)$item['quantity']; ?></small>
                </div>
                <div class="text-danger">¥<?php echo number_format((float)$item['line_total'], 2); ?></div>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card shadow-sm">
          <div class="card-body">
            <h5 class="card-title">收货与结算</h5>
            <p class="mb-1">商品总额：<span class="text-danger fw-semibold">¥<?php echo number_format($total, 2); ?></span></p>
            <p class="text-muted">运费：¥0.00（演示）</p>
            <form method="post" action="checkout.php">
              <div class="mb-3">
                <label class="form-label">选择地址</label>
                <?php if (!empty($addrList)): ?>
                  <select name="address_id" class="form-select mb-2">
                    <option value="0">选择已保存地址</option>
                    <?php foreach ($addrList as $a): ?>
                      <option value="<?php echo (int)$a['id']; ?>"><?php echo htmlspecialchars($a['label'] ?: '地址'); ?> - <?php echo htmlspecialchars($a['detail']); ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <div class="text-muted small mb-2">暂无保存地址，请填写新地址</div>
                <?php endif; ?>
                <label class="form-label mt-2">新增地址</label>
                <textarea name="address_new" class="form-control" rows="3" placeholder="若不选择上方地址，请输入新地址"></textarea>
              </div>
              <div class="d-grid">
                <button class="btn btn-primary" type="submit">提交订单</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
<?php close_db_connection($conn); ?>
