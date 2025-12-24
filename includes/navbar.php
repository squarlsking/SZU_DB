<?php
/**
 * 全站导航栏：首页、购物车、我的（含订单/收藏/投诉/退出），根据角色展示后台入口
 */
function render_navbar(string $active = ''): void {
    $username = $_SESSION['username'] ?? '';
    $role = $_SESSION['role'] ?? '';
    ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="index.php">特色时令商店</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link <?php echo $active === 'home' ? 'active' : ''; ?>" href="index.php">首页</a></li>
        <li class="nav-item"><a class="nav-link <?php echo $active === 'recommend' ? 'active' : ''; ?>" href="recommend.php">猜你喜欢</a></li>
        <li class="nav-item"><a class="nav-link <?php echo $active === 'cart' ? 'active' : ''; ?>" href="cart.php">购物车</a></li>
      </ul>
      <div class="d-flex align-items-center gap-2">
        <?php if ($username): ?>
          <span class="navbar-text text-white d-none d-md-inline">你好，<?php echo htmlspecialchars($username); ?></span>
          <div class="dropdown">
            <a class="btn btn-outline-light dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">我的</a>
            <ul class="dropdown-menu dropdown-menu-end">
              <?php if ($role === 'admin'): ?>
                <li><a class="dropdown-item" href="admin.php">后台</a></li>
                <li><a class="dropdown-item" href="complaints.php">投诉管理</a></li>
                <li><hr class="dropdown-divider"></li>
              <?php elseif ($role === 'seller'): ?>
                <li><a class="dropdown-item" href="seller.php">卖家后台</a></li>
                <li><a class="dropdown-item" href="seller_orders.php">卖家订单</a></li>
                <li><hr class="dropdown-divider"></li>
              <?php endif; ?>
              <li><a class="dropdown-item" href="my_orders.php">我的订单</a></li>
              <li><a class="dropdown-item" href="favorites.php">我的收藏</a></li>
              <li><a class="dropdown-item" href="complaints.php">我的投诉</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="login.php?action=logout">退出</a></li>
            </ul>
          </div>
        <?php else: ?>
          <a class="btn btn-outline-light" href="login.php">登录</a>
          <a class="btn btn-warning" href="register.php">注册</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>
    <?php
}
