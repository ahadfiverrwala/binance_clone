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

// Fetch user wallets with proper prepared statement
try {
    $stmt = $conn->prepare("SELECT * FROM wallets WHERE user_id = ? ORDER BY currency ASC");
    $stmt->execute([$user_id]);
    $wallets = $stmt->fetchAll();
} catch (PDOException $e) {
    $wallets = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Wallet fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}

// Fetch user transactions with proper prepared statement
try {
    $stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $transactions = $stmt->fetchAll();
} catch (PDOException $e) {
    $transactions = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Transaction fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}

// Fetch user orders for portfolio analysis
try {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll();
} catch (PDOException $e) {
    $orders = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Orders fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}

// Calculate portfolio statistics
$total_portfolio_value = 0;
$crypto_prices = [
    'BTC' => 50000,
    'ETH' => 3000,
    'BNB' => 300,
    'USD' => 1
];

$portfolio_breakdown = [];
foreach ($wallets as $wallet) {
    $currency = $wallet['currency'];
    $balance = floatval($wallet['balance']);
    $price = isset($crypto_prices[$currency]) ? $crypto_prices[$currency] : 0;
    $value = $balance * $price;
    
    $portfolio_breakdown[] = [
        'currency' => $currency,
        'balance' => $balance,
        'price' => $price,
        'value' => $value
    ];
    
    $total_portfolio_value += $value;
}

// Calculate total deposits and withdrawals
$total_deposits = 0;
$total_withdrawals = 0;
foreach ($transactions as $tx) {
    $currency = $tx['currency'];
    $amount = floatval($tx['amount']);
    $price = isset($crypto_prices[$currency]) ? $crypto_prices[$currency] : 0;
    $value = $amount * $price;
    
    if ($tx['type'] === 'deposit') {
        $total_deposits += $value;
    } else {
        $total_withdrawals += $value;
    }
}

$net_profit_loss = $total_portfolio_value - ($total_deposits - $total_withdrawals);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portfolio - Crypto Exchange</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0c0c0c 0%, #1a1a1a 25%, #0f172a 50%, #1a1a1a 75%, #0c0c0c 100%);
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
            max-width: 1500px;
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
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }
        
        .stat-card {
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(20px);
            padding: 2.5rem;
            border-radius: 20px;
            text-align: center;
            border: 1px solid rgba(240, 185, 11, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
        }
        
        .stat-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 30px 60px rgba(240, 185, 11, 0.15);
            border-color: rgba(240, 185, 11, 0.4);
        }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 800;
            color: #f0b90b;
            margin-bottom: 1rem;
            text-shadow: 0 0 30px rgba(240, 185, 11, 0.6);
            animation: glow 2s ease-in-out infinite alternate;
        }
        
        @keyframes glow {
            from { text-shadow: 0 0 20px rgba(240, 185, 11, 0.6); }
            to { text-shadow: 0 0 30px rgba(240, 185, 11, 0.8); }
        }
        
        .stat-label {
            color: #ccc;
            font-size: 1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        
        .positive { 
            color: #4caf50; 
            text-shadow: 0 0 20px rgba(76, 175, 80, 0.6);
        }
        .negative { 
            color: #f44336; 
            text-shadow: 0 0 20px rgba(244, 67, 54, 0.6);
        }
        
        .chart-container {
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(20px);
            padding: 2.5rem;
            border-radius: 20px;
            border: 1px solid rgba(240, 185, 11, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .chart-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
        }
        
        .chart-container:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px rgba(240, 185, 11, 0.1);
            border-color: rgba(240, 185, 11, 0.4);
        }
        
        .portfolio-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3rem;
            margin-bottom: 3rem;
        }
        
        canvas {
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        
        .crypto-icon {
            font-size: 1.2rem;
            margin-right: 0.5rem;
        }
        
        @media (max-width: 1000px) {
            .portfolio-grid {
                grid-template-columns: 1fr;
                gap: 2rem;
            }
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
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
            .stat-card {
                padding: 2rem;
            }
            .stat-value {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="javascript:window.location.href='index.php'">🏠 Home</a>
            <a href="javascript:window.location.href='trade.php'">📈 Trade</a>
            <a href="javascript:window.location.href='wallet.php'">💰 Wallet</a>
            <a href="javascript:window.location.href='portfolio.php'">📊 Portfolio <span class="vip-badge">VIP</span></a>
        </div>
        <a href="javascript:window.location.href='logout.php'">🚪 Logout</a>
    </div>
    <div class="container">
        <!-- Portfolio Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($total_portfolio_value, 2); ?></div>
                <div class="stat-label">Total Portfolio Value</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($total_deposits, 2); ?></div>
                <div class="stat-label">Total Deposits</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">$<?php echo number_format($total_withdrawals, 2); ?></div>
                <div class="stat-label">Total Withdrawals</div>
            </div>
            <div class="stat-card">
                <div class="stat-value <?php echo $net_profit_loss >= 0 ? 'positive' : 'negative'; ?>">
                    $<?php echo number_format($net_profit_loss, 2); ?>
                </div>
                <div class="stat-label">Net P&L</div>
            </div>
        </div>

        <!-- Portfolio Breakdown Charts -->
        <div class="portfolio-grid">
            <div class="chart-container">
                <h2>Portfolio Allocation</h2>
                <canvas id="portfolioChart"></canvas>
            </div>
            <div class="chart-container">
                <h2>Asset Values</h2>
                <canvas id="valueChart"></canvas>
            </div>
        </div>

        <div class="section">
            <h2>Portfolio Holdings</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Currency</th>
                        <th>Balance</th>
                        <th>Current Price</th>
                        <th>Value (USD)</th>
                        <th>Allocation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($portfolio_breakdown)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #888;">No holdings found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($portfolio_breakdown as $asset): ?>
                            <?php $allocation = $total_portfolio_value > 0 ? ($asset['value'] / $total_portfolio_value) * 100 : 0; ?>
                            <tr>
                                <td>
                                    <span class="crypto-icon">
                                        <?php 
                                        $icons = ['BTC' => '₿', 'ETH' => 'Ξ', 'BNB' => '🔸', 'USD' => '💵'];
                                        echo isset($icons[$asset['currency']]) ? $icons[$asset['currency']] : '🪙';
                                        ?>
                                    </span>
                                    <?php echo htmlspecialchars($asset['currency']); ?>
                                </td>
                                <td><?php echo number_format($asset['balance'], 8); ?></td>
                                <td>$<?php echo number_format($asset['price'], 2); ?></td>
                                <td style="font-weight: 700; color: #f0b90b;">$<?php echo number_format($asset['value'], 2); ?></td>
                                <td style="font-weight: 600;"><?php echo number_format($allocation, 1); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section">
            <h2>Recent Orders</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Pair</th>
                        <th>Type</th>
                        <th>Side</th>
                        <th>Amount</th>
                        <th>Price</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #888;">No orders found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach (array_slice($orders, 0, 10) as $order): ?>
                            <tr>
                                <td><?php echo date('M j, Y H:i', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <span class="crypto-icon">
                                        <?php 
                                        $pair_icon = explode('/', $order['pair'])[0];
                                        $icons = ['BTC' => '₿', 'ETH' => 'Ξ', 'BNB' => '🔸'];
                                        echo isset($icons[$pair_icon]) ? $icons[$pair_icon] : '🪙';
                                        ?>
                                    </span>
                                    <?php echo htmlspecialchars($order['pair']); ?>
                                </td>
                                <td><?php echo ucfirst($order['type']); ?></td>
                                <td style="color: <?php echo $order['side'] === 'buy' ? '#4caf50' : '#f44336'; ?>; font-weight: 700; text-shadow: 0 0 10px <?php echo $order['side'] === 'buy' ? 'rgba(76, 175, 80, 0.5)' : 'rgba(244, 67, 54, 0.5)'; ?>">
                                    <?php echo $order['side'] === 'buy' ? '🟢 Buy' : '🔴 Sell'; ?>
                                </td>
                                <td><?php echo number_format($order['amount'], 8); ?></td>
                                <td>
                                    <?php echo $order['price'] ? '$' . number_format($order['price'], 2) : '📊 Market'; ?>
                                </td>
                                <td style="color: <?php echo $order['status'] === 'filled' ? '#4caf50' : ($order['status'] === 'pending' ? '#ff9800' : '#f44336'); ?>; font-weight: 700; text-shadow: 0 0 10px <?php echo $order['status'] === 'filled' ? 'rgba(76, 175, 80, 0.5)' : ($order['status'] === 'pending' ? 'rgba(255, 152, 0, 0.5)' : 'rgba(244, 67, 54, 0.5)'); ?>">
                                    <?php 
                                    $status_icons = ['filled' => '✅', 'pending' => '⏳', 'cancelled' => '❌'];
                                    echo isset($status_icons[$order['status']]) ? $status_icons[$order['status']] . ' ' : '';
                                    echo ucfirst($order['status']); 
                                    ?>
                                </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="section">
            <h2>Transaction History</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Currency</th>
                        <th>Amount</th>
                        <th>Value (USD)</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; color: #888;">No transactions found</td>
                        </tr>
                    <?php else: ?>
                                                <?php foreach (array_slice($transactions, 0, 10) as $tx): ?>
                            <?php 
                            $tx_price = isset($crypto_prices[$tx['currency']]) ? $crypto_prices[$tx['currency']] : 0;
                            $tx_value = floatval($tx['amount']) * $tx_price;
                            ?>
                            <tr>
                                <td><?php echo date('M j, Y H:i', strtotime($tx['created_at'])); ?></td>
                                <td style="color: <?php echo $tx['type'] === 'deposit' ? '#4caf50' : '#f44336'; ?>; font-weight: 700; text-shadow: 0 0 10px <?php echo $tx['type'] === 'deposit' ? 'rgba(76, 175, 80, 0.5)' : 'rgba(244, 67, 54, 0.5)'; ?>">
                                    <?php echo $tx['type'] === 'deposit' ? '⬇️ Deposit' : '⬆️ Withdrawal'; ?>
                                </td>
                                <td>
                                    <span class="crypto-icon">
                                        <?php 
                                        $icons = ['BTC' => '₿', 'ETH' => 'Ξ', 'BNB' => '🔸', 'USD' => '💵'];
                                        echo isset($icons[$tx['currency']]) ? $icons[$tx['currency']] : '🪙';
                                        ?>
                                    </span>
                                    <?php echo htmlspecialchars($tx['currency']); ?>
                                </td>
                                <td><?php echo number_format($tx['amount'], 8); ?></td>
                                <td style="font-weight: 700; color: #f0b90b;">$<?php echo number_format($tx_value, 2); ?></td>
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
    
    <script>
        // Portfolio Allocation Pie Chart
        const portfolioCtx = document.getElementById('portfolioChart').getContext('2d');
        const portfolioData = {
            labels: [<?php foreach ($portfolio_breakdown as $asset): echo "'" . $asset['currency'] . "',"; endforeach; ?>],
            datasets: [{
                data: [<?php foreach ($portfolio_breakdown as $asset): echo $asset['value'] . ","; endforeach; ?>],
                backgroundColor: ['#f0b90b', '#4caf50', '#2196f3', '#ff9800', '#9c27b0']
            }]
        };
        
        new Chart(portfolioCtx, {
            type: 'doughnut',
            data: portfolioData,
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        labels: {
                            color: '#fff'
                        }
                    }
                }
            }
        });

        // Asset Values Bar Chart
        const valueCtx = document.getElementById('valueChart').getContext('2d');
        const valueData = {
            labels: [<?php foreach ($portfolio_breakdown as $asset): echo "'" . $asset['currency'] . "',"; endforeach; ?>],
            datasets: [{
                label: 'Value (USD)',
                data: [<?php foreach ($portfolio_breakdown as $asset): echo $asset['value'] . ","; endforeach; ?>],
                backgroundColor: '#f0b90b',
                borderColor: '#d4a00a',
                borderWidth: 1
            }]
        };
        
        new Chart(valueCtx, {
            type: 'bar',
            data: valueData,
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        labels: {
                            color: '#fff'
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: '#fff',
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: '#3a3a5a'
                        }
                    },
                    x: {
                        ticks: {
                            color: '#fff'
                        },
                        grid: {
                            color: '#3a3a5a'
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>