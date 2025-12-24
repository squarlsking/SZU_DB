<?php
/**
 * 调试页面：查看系统状态、数据库结构、错误日志
 */
session_start();
require_once __DIR__ . '/config/db.php';

// 安全检查：仅允许 localhost 或已登录管理员访问
$isLocalhost = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', 'localhost', '::1']);
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';

if (!$isLocalhost && !$isAdmin) {
    die('Access Denied');
}

$conn = get_db_connection();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>系统调试 - MarketProject</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: monospace; background: #1e1e1e; color: #d4d4d4; }
        .card { background: #252526; border: 1px solid #3e3e42; }
        .table { color: #d4d4d4; }
        .table-dark { background: #1e1e1e; }
        code { background: #1e1e1e; color: #ce9178; padding: 2px 6px; }
        pre { background: #1e1e1e; color: #d4d4d4; padding: 10px; border-radius: 4px; overflow-x: auto; }
    </style>
</head>
<body>
<div class="container-fluid py-4">
    <h2 class="mb-4 text-warning">🔧 MarketProject 系统调试</h2>

    <!-- PHP 信息 -->
    <div class="card mb-4">
        <div class="card-header bg-dark">
            <h5 class="mb-0">📋 PHP 环境信息</h5>
        </div>
        <div class="card-body">
            <table class="table table-sm table-dark">
                <tr>
                    <td>PHP 版本：</td>
                    <td><strong><?php echo phpversion(); ?></strong></td>
                </tr>
                <tr>
                    <td>扩展：</td>
                    <td>MySQLi: <?php echo extension_loaded('mysqli') ? '✓' : '✗'; ?>, 
                        PDO: <?php echo extension_loaded('pdo') ? '✓' : '✗'; ?></td>
                </tr>
                <tr>
                    <td>当前用户：</td>
                    <td><?php echo htmlspecialchars($_SESSION['username'] ?? 'unknown'); ?> 
                        (<?php echo htmlspecialchars($_SESSION['role'] ?? 'guest'); ?>)</td>
                </tr>
            </table>
        </div>
    </div>

    <!-- 数据库连接测试 -->
    <div class="card mb-4">
        <div class="card-header bg-dark">
            <h5 class="mb-0">🗄️ 数据库连接</h5>
        </div>
        <div class="card-body">
            <?php
            if ($conn && !$conn->connect_error) {
                echo '<div class="alert alert-success mb-0">✓ 数据库连接成功</div>';
                echo '<table class="table table-sm table-dark mt-2">';
                echo '<tr><td>服务器：</td><td>' . $conn->server_info . '</td></tr>';
                echo '<tr><td>数据库名：</td><td>' . htmlspecialchars(getenv('DB_NAME') ?: 'market_db') . '</td></tr>';
                $charset = $conn->get_charset();
                echo '<tr><td>字符集：</td><td>' . ($charset ? $charset->charset : 'utf8mb4') . '</td></tr>';
                echo '</table>';
            } else {
                echo '<div class="alert alert-danger mb-0">✗ 连接失败：' . ($conn ? $conn->connect_error : 'connection object error') . '</div>';
            }
            ?>
        </div>
    </div>

    <!-- users 表结构 -->
    <div class="card mb-4">
        <div class="card-header bg-dark">
            <h5 class="mb-0">📊 users 表结构</h5>
        </div>
        <div class="card-body">
            <table class="table table-sm table-dark table-bordered">
                <thead>
                    <tr class="table-secondary">
                        <th>字段名</th>
                        <th>类型</th>
                        <th>NULL</th>
                        <th>默认值</th>
                        <th>额外</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $res = $conn->query("SHOW COLUMNS FROM users");
                    if ($res) {
                        while ($row = $res->fetch_assoc()) {
                            echo '<tr>';
                            echo '<td><code>' . htmlspecialchars($row['Field']) . '</code></td>';
                            echo '<td>' . htmlspecialchars($row['Type']) . '</td>';
                            echo '<td>' . $row['Null'] . '</td>';
                            echo '<td>' . htmlspecialchars($row['Default'] ?? 'NULL') . '</td>';
                            echo '<td>' . htmlspecialchars($row['Extra'] ?? '-') . '</td>';
                            echo '</tr>';
                        }
                        $res->close();
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 测试创建卖家 -->
    <div class="card mb-4">
        <div class="card-header bg-dark">
            <h5 class="mb-0">🧪 创建卖家账号测试</h5>
        </div>
        <div class="card-body">
            <form method="post" action="debug.php">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">用户名</label>
                        <input type="text" name="test_username" class="form-control" value="test_seller_<?php echo time(); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">密码</label>
                        <input type="password" name="test_password" class="form-control" value="password123">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">邮箱</label>
                        <input type="email" name="test_email" class="form-control" value="test@example.com">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-warning" type="submit" name="test_create" value="1">
                            测试创建卖家
                        </button>
                    </div>
                </div>
            </form>

            <?php
            if ($_POST['test_create'] ?? 0) {
                $username = trim($_POST['test_username'] ?? '');
                $password = trim($_POST['test_password'] ?? '');
                $email = trim($_POST['test_email'] ?? '');
                
                echo '<div class="mt-3"><strong>测试日志：</strong><pre style="font-size:12px;">';
                
                // 日志1：验证输入
                echo "1. 检查输入：\n";
                echo "   username: $username\n";
                echo "   password: " . str_repeat('*', strlen($password)) . "\n";
                echo "   email: $email\n";
                if (!$username || !$password) {
                    echo "   ❌ 输入有缺失\n";
                    echo "</pre></div>";
                } else {
                    echo "   ✓ 输入完整\n\n";
                    
                    // 日志2：检查是否存在
                    echo "2. 检查用户名是否已存在：\n";
                    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
                    if ($stmt) {
                        $stmt->bind_param('s', $username);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        $exists = $res->num_rows > 0;
                        $stmt->close();
                        echo "   " . ($exists ? "❌ 用户名已存在" : "✓ 用户名可用") . "\n\n";
                        
                        if (!$exists) {
                            // 日志3：尝试创建
                            echo "3. 尝试创建卖家账号：\n";
                            $role = 'seller';
                            $status = 'active';
                            $hash = password_hash($password, PASSWORD_DEFAULT);
                            
                            // 先检查表结构
                            $cols = [];
                            $resCol = $conn->query("SHOW COLUMNS FROM users");
                            if ($resCol) {
                                while ($c = $resCol->fetch_assoc()) { $cols[$c['Field']] = 1; }
                                $resCol->close();
                            }
                            
                            $hasAccountStatus = isset($cols['account_status']);
                            echo "   表中有 account_status 字段: " . ($hasAccountStatus ? "✓ 是" : "✗ 否") . "\n";
                            
                            // 尝试使用 account_status
                            if ($hasAccountStatus) {
                                echo "   尝试方案1：INSERT with account_status\n";
                                $stmt2 = $conn->prepare("INSERT INTO users (username, password_hash, email, role, status, account_status, created_at) VALUES (?,?,?,?,?,?,NOW())");
                                if ($stmt2) {
                                    $accountStatus = 'active';
                                    $stmt2->bind_param('ssssss', $username, $hash, $email, $role, $status, $accountStatus);
                                    if ($stmt2->execute()) {
                                        echo "   ✓ 创建成功！用户ID: " . $stmt2->insert_id . "\n";
                                    } else {
                                        echo "   ❌ 执行失败：" . $stmt2->error . "\n";
                                    }
                                    $stmt2->close();
                                } else {
                                    echo "   ❌ Prepare 失败：" . $conn->error . "\n";
                                }
                            } else {
                                echo "   尝试方案2：INSERT without account_status\n";
                                $stmt2 = $conn->prepare("INSERT INTO users (username, password_hash, email, role, status, created_at) VALUES (?,?,?,?,?,NOW())");
                                if ($stmt2) {
                                    $stmt2->bind_param('sssss', $username, $hash, $email, $role, $status);
                                    if ($stmt2->execute()) {
                                        echo "   ✓ 创建成功！用户ID: " . $stmt2->insert_id . "\n";
                                    } else {
                                        echo "   ❌ 执行失败：" . $stmt2->error . "\n";
                                    }
                                    $stmt2->close();
                                } else {
                                    echo "   ❌ Prepare 失败：" . $conn->error . "\n";
                                }
                            }
                        }
                    } else {
                        echo "   ❌ Prepare 失败：" . $conn->error . "\n";
                    }
                    
                    echo "</pre></div>";
                }
            }
            ?>
        </div>
    </div>

    <!-- PHP 错误日志 -->
    <div class="card mb-4">
        <div class="card-header bg-dark">
            <h5 class="mb-0">📝 PHP 配置</h5>
        </div>
        <div class="card-body">
            <table class="table table-sm table-dark">
                <tr>
                    <td>display_errors：</td>
                    <td><?php echo ini_get('display_errors') ? '✓ ON' : '✗ OFF'; ?></td>
                </tr>
                <tr>
                    <td>error_reporting：</td>
                    <td><?php echo ini_get('error_reporting'); ?></td>
                </tr>
                <tr>
                    <td>error_log：</td>
                    <td><code><?php echo ini_get('error_log') ?: '(default)'; ?></code></td>
                </tr>
                <tr>
                    <td>max_execution_time：</td>
                    <td><?php echo ini_get('max_execution_time'); ?>s</td>
                </tr>
            </table>
        </div>
    </div>

    <div class="alert alert-info">
        <strong>💡 提示：</strong> 此页面仅用于调试。生产环境应删除此文件。
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
