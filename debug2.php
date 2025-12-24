<?php
/**
 * Debug2.php - 调试投诉状态更新问题
 */
session_start();
require_once __DIR__ . '/config/db.php';
$conn = get_db_connection();

// 模拟管理员身份
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['role'] = 'admin';

$output = [];
$output[] = "=== 投诉状态更新调试 ===\n";

// 【步骤0】执行状态枚举迁移（将英文旧值迁移为中文/标准值）
$output[] = "【步骤0】尝试迁移 complaints.status 枚举与数据";
$resStatus = $conn->query("SHOW COLUMNS FROM complaints WHERE Field='status'");
if ($resStatus && ($sc = $resStatus->fetch_assoc())) {
    $type = strtolower($sc['Type'] ?? '');
    $output[] = "  当前类型: " . $sc['Type'];
    if (strpos($type, "'open'") !== false || strpos($type, "'processing'") !== false || strpos($type, "'resolved'") !== false || strpos($type, "'rejected'") !== false) {
        $ok = true;
        // 1) 扩充枚举以包含新旧所有值
        $sql1 = "ALTER TABLE complaints MODIFY COLUMN status ENUM('open','processing','resolved','rejected','pending','处理中','已解决','已关闭') NOT NULL DEFAULT 'pending'";
        $ok = $ok && $conn->query($sql1);
        $output[] = ($ok ? "  ✓ 扩充枚举成功" : "  ✗ 扩充失败: ".$conn->error);
        // 2) 迁移数据
        $steps = [
          "UPDATE complaints SET status='pending' WHERE status='open'",
          "UPDATE complaints SET status='处理中' WHERE status='processing'",
          "UPDATE complaints SET status='已解决' WHERE status='resolved'",
          "UPDATE complaints SET status='已关闭' WHERE status='rejected'",
        ];
        foreach ($steps as $idx => $sql) {
            $ok2 = $conn->query($sql);
            $output[] = ($ok2 ? "  ✓ 数据迁移步骤".($idx+1)." 成功" : "  ✗ 数据迁移步骤".($idx+1)." 失败: ".$conn->error);
        }
        // 3) 收敛为目标枚举
        $sql3 = "ALTER TABLE complaints MODIFY COLUMN status ENUM('pending','处理中','已解决','已关闭') NOT NULL DEFAULT 'pending'";
        $ok3 = $conn->query($sql3);
        $output[] = ($ok3 ? "  ✓ 收敛为最终枚举成功" : "  ✗ 收敛失败: ".$conn->error);
    } else {
        $output[] = "  无需迁移（已是目标枚举）";
    }
}
if ($resStatus) $resStatus->close();

// 1. 检查表结构
$output[] = "\n【步骤1】检查 complaints 表结构：";
$columns = [];
$res = $conn->query("SHOW COLUMNS FROM complaints");
while ($col = $res->fetch_assoc()) {
    $columns[] = $col['Field'] . ' (' . $col['Type'] . ')';
}
$output[] = "字段列表：\n  " . implode("\n  ", $columns);
$res->close();

// 2. 查看现有投诉数据
$output[] = "\n【步骤2】查看现有投诉：";
$res = $conn->query("SELECT id, order_id, user_id, category, status, admin_reply, created_at, updated_at FROM complaints ORDER BY id DESC LIMIT 5");
if ($res->num_rows === 0) {
    $output[] = "  没有投诉记录";
} else {
    while ($row = $res->fetch_assoc()) {
        $output[] = sprintf("  ID=%d, 订单=%d, 用户=%d, 类别=%s, 状态=%s, 回复=%s, 创建=%s, 更新=%s",
            $row['id'], $row['order_id'], $row['user_id'], $row['category'], 
            $row['status'], $row['admin_reply'] ?: '无', $row['created_at'], $row['updated_at'] ?? '未设置');
    }
}
$res->close();

// 3. 测试更新操作
$output[] = "\n【步骤3】测试更新投诉状态：";

// 获取第一条投诉ID
$testId = null;
$res = $conn->query("SELECT id FROM complaints ORDER BY id DESC LIMIT 1");
if ($res->num_rows > 0) {
    $testId = $res->fetch_assoc()['id'];
}
$res->close();

if ($testId) {
    $output[] = "  使用投诉ID: {$testId}";
    
    // 尝试更新
    $newStatus = '处理中';
    $newReply = '测试回复 - ' . date('Y-m-d H:i:s');
    
    $output[] = "  准备更新：status='{$newStatus}', admin_reply='{$newReply}'";
    
    $stmt = $conn->prepare("UPDATE complaints SET status=?, admin_reply=?, updated_at=NOW() WHERE id=?");
    if (!$stmt) {
        $output[] = "  ✗ Prepare失败: " . $conn->error;
    } else {
        $output[] = "  ✓ Prepare成功";
        $stmt->bind_param('ssi', $newStatus, $newReply, $testId);
        
        if ($stmt->execute()) {
            $affected = $stmt->affected_rows;
            $output[] = "  ✓ Execute成功，影响行数: {$affected}";
            
            // 验证更新结果
            $stmt->close();
            $resCheck = $conn->query("SELECT status, admin_reply, updated_at FROM complaints WHERE id={$testId}");
            if ($resCheck && $row = $resCheck->fetch_assoc()) {
                $output[] = "  验证结果：";
                $output[] = "    status = " . $row['status'];
                $output[] = "    admin_reply = " . ($row['admin_reply'] ?: '空');
                $output[] = "    updated_at = " . ($row['updated_at'] ?? '未设置');
            }
            $resCheck->close();
        } else {
            $output[] = "  ✗ Execute失败: " . $stmt->error;
            $stmt->close();
        }
    }
} else {
    $output[] = "  没有投诉数据可供测试";
}

// 4. 测试完整的POST流程
$output[] = "\n【步骤4】模拟POST请求更新：";
if ($testId) {
    $_POST['action'] = 'handle';
    $_POST['complaint_id'] = $testId;
    $_POST['status'] = '已解决';
    $_POST['reply'] = '模拟POST更新 - ' . date('Y-m-d H:i:s');
    
    $output[] = "  POST数据：";
    $output[] = "    action = " . $_POST['action'];
    $output[] = "    complaint_id = " . $_POST['complaint_id'];
    $output[] = "    status = " . $_POST['status'];
    $output[] = "    reply = " . $_POST['reply'];
    
    // 执行更新逻辑（从complaints.php复制）
    $action = $_POST['action'] ?? '';
    if ($action === 'handle') {
        $complaintId = (int)($_POST['complaint_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        $reply = trim($_POST['reply'] ?? '');
        
        $output[] = "  解析后：complaint_id={$complaintId}, status='{$newStatus}', reply='{$reply}'";
        
        if ($complaintId > 0 && !empty($newStatus)) {
            $stmt = $conn->prepare("UPDATE complaints SET status=?, admin_reply=?, updated_at=NOW() WHERE id=?");
            if (!$stmt) {
                $output[] = "  ✗ Prepare失败: " . $conn->error;
            } else {
                $output[] = "  ✓ Prepare成功";
                $stmt->bind_param('ssi', $newStatus, $reply, $complaintId);
                if ($stmt->execute()) {
                    $affected = $stmt->affected_rows;
                    $output[] = "  ✓ Execute成功，影响行数: {$affected}";
                    
                    // 最终验证
                    $stmt->close();
                    $resCheck = $conn->query("SELECT status, admin_reply, updated_at FROM complaints WHERE id={$complaintId}");
                    if ($resCheck && $row = $resCheck->fetch_assoc()) {
                        $output[] = "  最终状态：";
                        $output[] = "    status = " . $row['status'];
                        $output[] = "    admin_reply = " . ($row['admin_reply'] ?: '空');
                        $output[] = "    updated_at = " . ($row['updated_at'] ?? '未设置');
                    }
                    $resCheck->close();
                } else {
                    $output[] = "  ✗ Execute失败: " . $stmt->error;
                    $stmt->close();
                }
            }
        } else {
            $output[] = "  ✗ 参数验证失败：complaintId={$complaintId}, newStatus='{$newStatus}'";
        }
    }
}

// 5. 检查status枚举值
$output[] = "\n【步骤5】检查status字段枚举值：";
$res = $conn->query("SHOW COLUMNS FROM complaints WHERE Field='status'");
if ($res && $col = $res->fetch_assoc()) {
    $output[] = "  Type: " . $col['Type'];
    $output[] = "  Default: " . $col['Default'];
}
$res->close();

close_db_connection($conn);

// 输出结果
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>投诉状态更新调试</title>
    <style>
        body { font-family: 'Courier New', monospace; background: #1e1e1e; color: #d4d4d4; padding: 20px; }
        pre { background: #252526; padding: 20px; border-radius: 5px; border-left: 4px solid #007acc; overflow-x: auto; }
        h2 { color: #4ec9b0; }
        .success { color: #4ec9b0; }
        .error { color: #f48771; }
    </style>
</head>
<body>
    <h2>🔍 投诉状态更新调试报告</h2>
    <pre><?php echo htmlspecialchars(implode("\n", $output)); ?></pre>
</body>
</html>
