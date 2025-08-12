<?php
require 'db.php';
if (!isset($_SESSION['user_id'])) {
    echo "<script>window.location.href='login.php';</script>";
    exit;
}
// Verify user exists in database
$user_id = $_SESSION['user_id'];
try {
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    if (!$stmt->fetch()) {
        session_destroy();
        echo "<script>window.location.href='login.php';</script>";
        exit;
    }
} catch (PDOException $e) {
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - User validation error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
    echo "<script>window.location.href='login.php';</script>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $currency = trim($_POST['currency']);
        $amount = floatval($_POST['amount']);
        $type = trim($_POST['type']);
        
        // Validate inputs
        if (empty($currency) || !in_array($currency, ['BTC', 'ETH', 'BNB', 'USD'])) {
            throw new Exception('Invalid currency selected');
        }
        
        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }
        
        if (!in_array($type, ['deposit', 'withdrawal'])) {
            throw new Exception('Invalid transaction type');
        }
        
        // For withdrawals, check if user has sufficient balance
        if ($type === 'withdrawal') {
            $stmt = $conn->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency = ?");
            $stmt->execute([$user_id, $currency]);
            $wallet = $stmt->fetch();
            
            if (!$wallet || $wallet['balance'] < $amount) {
                throw new Exception('Insufficient ' . $currency . ' balance for withdrawal');
            }
        }
        
        // Start transaction
        $conn->beginTransaction();
        
        // Insert transaction record
        $stmt = $conn->prepare("INSERT INTO transactions (user_id, currency, amount, type, status) VALUES (?, ?, ?, ?, 'completed')");
        $stmt->execute([$user_id, $currency, $amount, $type]);
        
        // Update wallet balance
        $address = bin2hex(random_bytes(16)); // Mock wallet address
        if ($type === 'deposit') {
            $stmt = $conn->prepare("INSERT INTO wallets (user_id, currency, balance, address) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?");
            $stmt->execute([$user_id, $currency, $amount, $address, $amount]);
        } else {
            $stmt = $conn->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency = ?");
            $stmt->execute([$amount, $user_id, $currency]);
        }
        
        $conn->commit();
        echo "<script>alert('Transaction processed successfully'); window.location.href='wallet.php';</script>";
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollback();
        }
        file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Wallet transaction error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
        echo "<script>alert('Error processing transaction: " . htmlspecialchars($e->getMessage()) . "'); window.location.href='wallet.php';</script>";
    }
}
// Fetch user wallets with proper prepared statement
try {
    $stmt = $conn->prepare("SELECT * FROM wallets WHERE user_id = ? ORDER BY currency ASC");
    $stmt->execute([$user_id]);
    $wallets = $stmt->fetchAll();
} catch (PDOException $e) {
    $wallets = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Wallet fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}

// Fetch recent transactions
try {
    $stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$user_id]);
    $recent_transactions = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent_transactions = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Transaction fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wallet - Crypto Exchange</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0c0c0c 0%, #1a1a1a 25%, #1f2937 50%, #1a1a1a 75%, #0c0c0c 100%);
            background-size: 400% 400%;
            animation: gradientShift 15s ease infinite;
            color: #fff;
            margin: 0;
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        @keyframes gradientShift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        
        .navbar {
            background: rgba(0, 0, 0, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 2px solid #f0b90b;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 8px 32px rgba(240, 185, 11, 0.1);
        }
        
        .navbar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
            animation: shimmer 3s ease-in-out infinite;
        }
        
        @keyframes shimmer {
            0%, 100% { opacity: 0; }
            50% { opacity: 1; }
        }
        
        .navbar a {
            color: #f0b90b;
            text-decoration: none;
            margin: 0 1.5rem;
            font-weight: 600;
            font-size: 1.1rem;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .navbar a::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(240, 185, 11, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .navbar a:hover::before {
            left: 100%;
        }
        
        .navbar a:hover {
            background: rgba(240, 185, 11, 0.1);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(240, 185, 11, 0.3);
        }
        
        .vip-badge {
            display: inline-block;
            background: linear-gradient(45deg, #f0b90b, #ffd700);
            color: #000;
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            margin-left: 0.5rem;
            animation: pulse 2s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        .container {
            padding: 3rem 2rem;
            max-width: 1400px;
            margin: auto;
        }
        
        .section {
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(20px);
            padding: 2.5rem;
            border-radius: 20px;
            margin-bottom: 3rem;
            border: 1px solid rgba(240, 185, 11, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
        }
        
        .section:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px rgba(240, 185, 11, 0.1);
            border-color: rgba(240, 185, 11, 0.4);
        }
        
        h2 {
            color: #f0b90b;
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 2rem;
            text-align: center;
            position: relative;
            text-shadow: 0 0 20px rgba(240, 185, 11, 0.5);
        }
        
        h2::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 3px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
            border-radius: 2px;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
            position: relative;
        }
        
        label {
            display: block;
            margin-bottom: 0.8rem;
            font-weight: 600;
            color: #f0b90b;
            font-size: 1rem;
        }
        
        input, select {
            width: 100%;
            padding: 1rem 1.5rem;
            border: 2px solid rgba(240, 185, 11, 0.3);
            border-radius: 12px;
            background: rgba(0, 0, 0, 0.5);
            color: #fff;
            font-size: 1rem;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #f0b90b;
            box-shadow: 0 0 20px rgba(240, 185, 11, 0.3);
            transform: translateY(-2px);
        }
        
        button {
            width: 100%;
            padding: 1.2rem;
            background: linear-gradient(45deg, #f0b90b, #ffd700);
            border: none;
            border-radius: 12px;
            color: #000;
            font-weight: 700;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
            overflow: hidden;
        }
        
        button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.5s ease;
        }
        
        button:hover::before {
            left: 100%;
        }
        
        button:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(240, 185, 11, 0.4);
        }
        
        button:active {
            transform: translateY(-1px);
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            margin-top: 1.5rem;
        }
        
        .table th, .table td {
            padding: 1.2rem 1rem;
            text-align: left;
            border-bottom: 1px solid rgba(240, 185, 11, 0.1);
        }
        
        .table th {
            background: linear-gradient(45deg, rgba(240, 185, 11, 0.2), rgba(240, 185, 11, 0.1));
            color: #f0b90b;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 0.9rem;
        }
        
        .table tr {
            transition: all 0.3s ease;
        }
        
        .table tr:hover {
            background: rgba(240, 185, 11, 0.05);
            transform: scale(1.01);
        }
        
        .table td {
            font-weight: 500;
        }
        
        .wallet-icon {
            width: 24px;
            height: 24px;
            margin-right: 0.5rem;
            vertical-align: middle;
        }
        
        @media (max-width: 600px) {
            .navbar {
                flex-direction: column;
                padding: 1rem;
            }
            .navbar a {
                margin: 0.3rem 0.5rem;
                font-size: 1rem;
            }
            .container {
                padding: 2rem 1rem;
            }
            .section {
                padding: 1.5rem;
                margin-bottom: 2rem;
            }
            .table th, .table td {
                font-size: 0.85rem;
                padding: 0.8rem 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="javascript:window.location.href='index.php'">🏠 Home</a>
            <a href="javascript:window.location.href='trade.php'">📈 Trade</a>
            <a href="javascript:window.location.href='wallet.php'">💰 Wallet <span class="vip-badge">VIP</span></a>
            <a href="javascript:window.location.href='portfolio.php'">📊 Portfolio</a>
        </div>
        <a href="javascript:window.location.href='logout.php'">🚪 Logout</a>
    </div>
    <div class="container">
        <div class="section">
            <h2>Wallet</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Currency</th>
                        <th>Balance</th>
                        <th>Wallet Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($wallets as $wallet): ?>
                        <tr>
                            <td>
                                <?php 
                                $icons = ['BTC' => '₿', 'ETH' => 'Ξ', 'BNB' => '🔸', 'USD' => '💵'];
                                echo isset($icons[$wallet['currency']]) ? $icons[$wallet['currency']] . ' ' : '🪙 ';
                                echo htmlspecialchars($wallet['currency']); 
                                ?>
                            </td>
                            <td><?php echo number_format($wallet['balance'], 8); ?></td>
                            <td style="font-family: monospace; font-size: 0.9rem;"><?php echo htmlspecialchars($wallet['address']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="section">
            <h2>Deposit/Withdraw</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="currency">Currency</label>
                    <select id="currency" name="currency">
                        <option value="BTC">BTC</option>
                        <option value="ETH">ETH</option>
                        <option value="BNB">BNB</option>
                        <option value="USD">USD</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="amount">Amount</label>
                    <input type="number" id="amount" name="amount" step="0.00000001" required>
                </div>
                <div class="form-group">
                    <label for="type">Type</label>
                    <select id="type" name="type">
                        <option value="deposit">Deposit</option>
                        <option value="withdrawal">Withdrawal</option>
                    </select>
                </div>
                <button type="submit">Submit</button>
            </form>
        </div>
        <div class="section">
            <h2>Recent Transactions</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Currency</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_transactions)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #888;">No transactions found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_transactions as $tx): ?>
                            <tr>
                                <td><?php echo date('M j, Y H:i', strtotime($tx['created_at'])); ?></td>
                                <td style="color: <?php echo $tx['type'] === 'deposit' ? '#4caf50' : '#f44336'; ?>; font-weight: 700; text-shadow: 0 0 10px <?php echo $tx['type'] === 'deposit' ? 'rgba(76, 175, 80, 0.5)' : 'rgba(244, 67, 54, 0.5)'; ?>">
                                    <?php echo $tx['type'] === 'deposit' ? '⬇️ Deposit' : '⬆️ Withdrawal'; ?>
                                </td>
                                <td>
                                    <?php 
                                    $icons = ['BTC' => '₿', 'ETH' => 'Ξ', 'BNB' => '🔸', 'USD' => '💵'];
                                    echo isset($icons[$tx['currency']]) ? $icons[$tx['currency']] . ' ' : '🪙 ';
                                    echo htmlspecialchars($tx['currency']); 
                                    ?>
                                </td>
                                <td><?php echo number_format($tx['amount'], 8); ?></td>
                                <td style="color: <?php echo $tx['status'] === 'completed' ? '#4caf50' : ($tx['status'] === 'pending' ? '#ff9800' : '#f44336'); ?>; font-weight: 700; text-shadow: 0 0 10px <?php echo $tx['status'] === 'completed' ? 'rgba(76, 175, 80, 0.5)' : ($tx['status'] === 'pending' ? 'rgba(255, 152, 0, 0.5)' : 'rgba(244, 67, 54, 0.5)'); ?>">
                                    <?php 
                                    $status_icons = ['completed' => '✅', 'pending' => '⏳', 'failed' => '❌'];
                                    echo isset($status_icons[$tx['status']]) ? $status_icons[$tx['status']] . ' ' : '';
                                    echo ucfirst($tx['status']); 
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>