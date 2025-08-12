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
        $pair = $_POST['pair'];
        $type = $_POST['type'];
        $side = $_POST['side'];
        $amount = floatval($_POST['amount']);
        $price = isset($_POST['price']) && $_POST['price'] !== '' ? floatval($_POST['price']) : null;

        // Validate inputs
        if ($amount <= 0) {
            throw new Exception('Amount must be greater than 0');
        }
        if ($type !== 'market' && ($price === null || $price <= 0)) {
            throw new Exception('Price is required and must be greater than 0 for limit and stop-loss orders');
        }

        // Check if user has sufficient balance for buy orders
        if ($side === 'buy') {
            $currency = 'USD'; // Assuming USD for simplicity
            $total_cost = $type === 'market' ? $amount * 50000 : $amount * $price; // Mock price for market orders
            
            $stmt = $conn->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency = ?");
            $stmt->execute([$user_id, $currency]);
            $wallet = $stmt->fetch();
            
            if (!$wallet || $wallet['balance'] < $total_cost) {
                throw new Exception('Insufficient balance for this order');
            }
        } else {
            // For sell orders, check crypto balance
            $crypto_currency = explode('/', $pair)[0];
            $stmt = $conn->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency = ?");
            $stmt->execute([$user_id, $crypto_currency]);
            $wallet = $stmt->fetch();
            
            if (!$wallet || $wallet['balance'] < $amount) {
                throw new Exception('Insufficient ' . $crypto_currency . ' balance for this order');
            }
        }

        $stmt = $conn->prepare("INSERT INTO orders (user_id, pair, type, side, amount, price, status) VALUES (?, ?, ?, ?, ?, ?, 'filled')");
        $stmt->execute([$user_id, $pair, $type, $side, $amount, $price]);
        
        // Simulate order execution by updating wallet balances
        if ($side === 'buy') {
            $crypto_currency = explode('/', $pair)[0];
            $total_cost = $type === 'market' ? $amount * 50000 : $amount * $price;
            
            // Deduct USD
            $stmt = $conn->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency = 'USD'");
            $stmt->execute([$total_cost, $user_id]);
            
            // Add crypto
            $stmt = $conn->prepare("INSERT INTO wallets (user_id, currency, balance, address) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?");
            $address = bin2hex(random_bytes(16));
            $stmt->execute([$user_id, $crypto_currency, $amount, $address, $amount]);
        } else {
            $crypto_currency = explode('/', $pair)[0];
            $total_received = $type === 'market' ? $amount * 50000 : $amount * $price;
            
            // Deduct crypto
            $stmt = $conn->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency = ?");
            $stmt->execute([$amount, $user_id, $crypto_currency]);
            
            // Add USD
            $stmt = $conn->prepare("INSERT INTO wallets (user_id, currency, balance, address) VALUES (?, 'USD', ?, 'USD_WALLET') ON DUPLICATE KEY UPDATE balance = balance + ?");
            $stmt->execute([$user_id, $total_received, $total_received]);
        }
        
        echo "<script>alert('Order placed and executed successfully'); window.location.href='trade.php';</script>";
    } catch (Exception $e) {
        // Log error to file
        file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Order placement error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
        echo "<script>alert('Error placing order: " . htmlspecialchars($e->getMessage()) . "'); window.location.href='trade.php';</script>";
    }
}

// Fetch user's recent orders
try {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$user_id]);
    $recent_orders = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent_orders = [];
    file_put_contents('error.log', date('Y-m-d H:i:s') . ' - Order fetch error: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trade - Crypto Exchange</title>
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
            background: linear-gradient(135deg, #0c0c0c 0%, #1a1a1a 25%, #2d1810 50%, #1a1a1a 75%, #0c0c0c 100%);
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
            display: flex;
            gap: 3rem;
        }
        
        .chart-section, .order-section {
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(20px);
            padding: 2.5rem;
            border-radius: 20px;
            flex: 1;
            border: 1px solid rgba(240, 185, 11, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .chart-section::before, .order-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
        }
        
        .chart-section:hover, .order-section:hover {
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
        
        canvas {
            max-width: 100%;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }
        .order-history {
            margin-top: 4rem;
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
        
        .order-history::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, #f0b90b, transparent);
        }
        
        .order-history:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px rgba(240, 185, 11, 0.1);
            border-color: rgba(240, 185, 11, 0.4);
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 2rem;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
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
        
        .status-filled { 
            color: #4caf50; 
            font-weight: 700;
            text-shadow: 0 0 10px rgba(76, 175, 80, 0.5);
        }
        .status-pending { 
            color: #ff9800; 
            font-weight: 700;
            text-shadow: 0 0 10px rgba(255, 152, 0, 0.5);
        }
        .status-cancelled { 
            color: #f44336; 
            font-weight: 700;
            text-shadow: 0 0 10px rgba(244, 67, 54, 0.5);
        }
        
        @media (max-width: 800px) {
            .container {
                flex-direction: column;
                padding: 2rem 1rem;
                gap: 2rem;
            }
            .table th, .table td {
                font-size: 0.85rem;
                padding: 0.8rem 0.5rem;
            }
            .navbar {
                padding: 1rem;
            }
            .navbar a {
                margin: 0 0.5rem;
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="navbar">
        <div>
            <a href="javascript:window.location.href='index.php'">🏠 Home</a>
            <a href="javascript:window.location.href='trade.php'">📈 Trade <span class="vip-badge">VIP</span></a>
            <a href="javascript:window.location.href='wallet.php'">💰 Wallet</a>
            <a href="javascript:window.location.href='portfolio.php'">📊 Portfolio</a>
        </div>
        <a href="javascript:window.location.href='logout.php'">🚪 Logout</a>
    </div>
    <div class="container">
        <div class="chart-section">
            <h2>Price Chart</h2>
            <canvas id="priceChart"></canvas>
        </div>
        <div class="order-section">
            <h2>Place Order</h2>
            <form method="POST">
                <div class="form-group">
                    <label for="pair">Trading Pair</label>
                    <select id="pair" name="pair">
                        <option value="BTC/USD">BTC/USD</option>
                        <option value="ETH/USD">ETH/USD</option>
                        <option value="BNB/USD">BNB/USD</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="type">Order Type</label>
                    <select id="type" name="type">
                        <option value="market">Market</option>
                        <option value="limit">Limit</option>
                        <option value="stop_loss">Stop-Loss</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="side">Side</label>
                    <select id="side" name="side">
                        <option value="buy">Buy</option>
                        <option value="sell">Sell</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="amount">Amount</label>
                    <input type="number" id="amount" name="amount" step="0.00000001" min="0.00000001" required>
                </div>
                <div class="form-group">
                    <label for="price">Price (USD, optional for Market)</label>
                    <input type="number" id="price" name="price" step="0.01" min="0">
                </div>
                <button type="submit">Place Order</button>
            </form>
        </div>
    </div>
    <div class="container">
        <div class="order-history">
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
                    <?php if (empty($recent_orders)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #888;">No orders found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_orders as $order): ?>
                            <tr>
                                <td><?php echo date('M j, Y H:i', strtotime($order['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($order['pair']); ?></td>
                                <td><?php echo ucfirst($order['type']); ?></td>
                                <td style="color: <?php echo $order['side'] === 'buy' ? '#4caf50' : '#f44336'; ?>">
                                    <?php echo ucfirst($order['side']); ?>
                                </td>
                                <td><?php echo number_format($order['amount'], 8); ?></td>
                                <td>
                                    <?php echo $order['price'] ? '$' . number_format($order['price'], 2) : 'Market'; ?>
                                </td>
                                <td class="status-<?php echo $order['status']; ?>">
                                    <?php echo ucfirst($order['status']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
        const ctx = document.getElementById('priceChart').getContext('2d');
        const priceChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: [],
                datasets: [{
                    label: 'BTC/USD Price',
                    data: [],
                    borderColor: '#f0b90b',
                    fill: false
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: false
                    }
                }
            }
        });

        async function fetchChartData() {
            const apiKey = 'CG-okNuw6BnPDRHVKmdyGB2BQP4';
            const url = 'https://api.coingecko.com/api/v3/coins/bitcoin/market_chart?vs_currency=usd&days=1&interval=hourly';
            try {
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'x-cg-api-key': apiKey
                    }
                });
                const data = await response.json();
                const prices = data.prices.slice(-5); // Last 5 hours
                priceChart.data.labels = prices.map(p => new Date(p[0]).toLocaleTimeString());
                priceChart.data.datasets[0].data = prices.map(p => p[1]);
                priceChart.update();
            } catch (error) {
                console.error('Error fetching chart data:', error);
            }
        }
        fetchChartData();
        setInterval(fetchChartData, 60000); // Update every minute
    </script>
</body>
</html>