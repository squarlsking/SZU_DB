<?php
/**
 * 购物车页面（Session 购物车）
 * - 支持加入、更新数量、移除、清空
 * - 漂亮的 Bootstrap 5 UI
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

// 初始化购物车结构：['items' => [product_id => qty]]
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = ['items' => []];
}

function add_to_cart(int $pid, int $qty = 1): void {
    if ($pid <= 0 || $qty <= 0) return;
    if (!isset($_SESSION['cart']['items'][$pid])) {
        $_SESSION['cart']['items'][$pid] = 0;
    }
    $_SESSION['cart']['items'][$pid] += $qty;
}
function update_cart(int $pid, int $qty): void {
    if ($pid <= 0) return;
    if ($qty <= 0) {
        unset($_SESSION['cart']['items'][$pid]);
    } else {
        $_SESSION['cart']['items'][$pid] = $qty;
    }
}
function remove_from_cart(int $pid): void {
    unset($_SESSION['cart']['items'][$pid]);
}
function clear_cart(): void {
    $_SESSION['cart'] = ['items' => []];
}

// 处理动作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $productId = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    $quantity = isset($_POST['quantity']) ? max(1, (int)$_POST['quantity']) : 1;

    switch ($action) {
        case 'add':
            add_to_cart($productId, $quantity);
            break;
        case 'update':
            update_cart($productId, $quantity);
            break;
        case 'remove':
            remove_from_cart($productId);
            break;
        case 'clear':
            clear_cart();
            break;
    }
    // 操作后重定向，避免重复提交
    header('Location: cart.php');
    exit;
}

// 根据购物车商品ID查询详情
$itemIds = array_keys($_SESSION['cart']['items']);
$items = [];
$total = 0.0;
if (!empty($itemIds)) {
    $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
    $types = str_repeat('i', count($itemIds));
    $sql = "SELECT id, name, price, image_url FROM products WHERE id IN ($placeholders) AND status = 'active'";
    $stmt = $conn->prepare($sql);
    // 动态绑定
    $bind = [$stmt, $types];
    foreach ($itemIds as $i => $val) { $bind[] = &$itemIds[$i]; }
    call_user_func_array('mysqli_stmt_bind_param', $bind);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $pid = (int)$row['id'];
        $qty = (int)($_SESSION['cart']['items'][$pid] ?? 0);
        $row['quantity'] = $qty;
        $row['line_total'] = $qty * (float)$row['price'];
        $items[$pid] = $row;
        $total += $row['line_total'];
    }
    $stmt->close();
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>购物车 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background-color: #f7f7f9; }
    .card { border: none; box-shadow: 0 0.5rem 1rem rgba(0,0,0,.08); }
    .table thead th { background: #f1f3f5; }
  </style>
</head>
<body>
<?php render_navbar('cart'); ?>

<div class="container py-4">
  <div class="row">
    <div class="col-lg-8">
      <div class="card mb-4">
        <div class="card-body">
          <h4 class="card-title mb-3">购物车</h4>
          <?php if (empty($items)): ?>
            <div class="alert alert-info">购物车为空，快去选购吧！</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table align-middle">
                <thead>
                  <tr>
                    <th>商品</th>
                    <th class="text-end">单价</th>
                    <th class="text-center" style="width:140px;">数量</th>
                    <th class="text-end">小计</th>
                    <th class="text-center">操作</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td>
                      <div class="d-flex align-items-center">
                        <?php if (!empty($it['image_url'])): ?>
                          <img src="<?php echo htmlspecialchars($it['image_url']); ?>" class="rounded me-3" alt="商品" style="width:80px;height:60px;object-fit:cover;">
                        <?php else: ?>
                          <div class="rounded me-3 bg-light d-flex align-items-center justify-content-center text-muted" style="width:80px;height:60px;font-size:0.75rem;">暂无</div>
                        <?php endif; ?>
                        <div>
                          <div class="fw-semibold"><?php echo htmlspecialchars($it['name']); ?></div>
                          <div class="text-muted">ID: <?php echo (int)$it['id']; ?></div>
                        </div>
                      </div>
                    </td>
                    <td class="text-end text-danger">¥<?php echo number_format((float)$it['price'], 2); ?></td>
                    <td class="text-center">
                      <div class="d-inline-flex align-items-center">
                        <form method="post" action="cart.php" class="me-1">
                          <input type="hidden" name="action" value="update">
                          <input type="hidden" name="product_id" value="<?php echo (int)$it['id']; ?>">
                          <input type="hidden" name="quantity" value="<?php echo max(1, (int)$it['quantity'] - 1); ?>">
                          <button class="btn btn-sm btn-outline-secondary" type="submit">-</button>
                        </form>
                        <span class="mx-2 fw-semibold"><?php echo (int)$it['quantity']; ?></span>
                        <form method="post" action="cart.php" class="ms-1">
                          <input type="hidden" name="action" value="update">
                          <input type="hidden" name="product_id" value="<?php echo (int)$it['id']; ?>">
                          <input type="hidden" name="quantity" value="<?php echo (int)$it['quantity'] + 1; ?>">
                          <button class="btn btn-sm btn-outline-secondary" type="submit">+</button>
                        </form>
                      </div>
                    </td>
                    <td class="text-end">¥<?php echo number_format((float)$it['line_total'], 2); ?></td>
                    <td class="text-center">
                      <form method="post" action="cart.php" class="d-inline">
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="product_id" value="<?php echo (int)$it['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger" type="submit">移除</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <form method="post" action="cart.php">
              <input type="hidden" name="action" value="clear">
              <button class="btn btn-outline-secondary" type="submit">清空购物车</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">订单摘要</h5>
          <ul class="list-group list-group-flush mb-3">
            <li class="list-group-item d-flex justify-content-between align-items-center">
              商品总额 <span class="fw-semibold">¥<?php echo number_format($total, 2); ?></span>
            </li>
            <li class="list-group-item d-flex justify-content-between align-items-center">
              运费 <span class="text-success">¥0.00</span>
            </li>
          </ul>
          <div class="d-grid">
            <?php if (empty($items)): ?>
              <button class="btn btn-primary" type="button" disabled>暂无商品</button>
            <?php elseif (empty($_SESSION['user_id'])): ?>
              <a class="btn btn-primary" href="login.php">登录后结算</a>
            <?php else: ?>
              <a class="btn btn-primary" href="checkout.php">去结算</a>
            <?php endif; ?>
          </div>
          <p class="text-muted mt-2 mb-0">支持数量加减、删除与清空；登录后可下单。</p>
        </div>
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
