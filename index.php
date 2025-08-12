<?php
require 'db.php';
if (!isset($_SESSION['user_id'])) {
    echo "<script>window.location.href='login.php';</script>";
    exit;
}

$user_id = $_SESSION['user_id'];
// Get user info
$stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Get user's wallet balances
$wallets = $conn->query("SELECT * FROM wallets WHERE user_id = $user_id")->fetchAll();
$total_balance = 0;
foreach ($wallets as $wallet) {
    $total_balance += $wallet['balance'];
}

// Get recent transactions
$transactions = $conn->query("SELECT * FROM transactions WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 5")->fetchAll();

// Get recent orders
$orders = $conn->query("SELECT * FROM orders WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 5")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Binance Pro Exchange</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0c0c0c 0%, #1a1a2e 25%, #16213e 50%, #0f0f23 75%, #000000 100%);
            min-height: 100vh;
            color: #fff;
            overflow-x: hidden;
        }
        
        .navbar {
            background: rgba(18, 18, 35, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255, 215, 0, 0.2);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #FFD700 0%, #FFA500 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .navbar-nav {
            display: flex;
            gap: 2rem;
            list-style: none;
        }
        
        .navbar-nav a {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            padding: 0.5rem 1rem;
            border-radius: 8px;
        }
        
        .navbar-nav a:hover, .navbar-nav a.active {
            color: #FFD700;
            background: rgba(255, 215, 0, 0.1);
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-info {
            color: rgba(255, 255, 255, 0.9);
            font-weight: 500;
        }
        
        .logout-btn {
            background: linear-gradient(135deg, #ff4757 0%, #ff3742 100%);
            border: none;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 71, 87, 0.4);
        }
        
        .dashboard-container {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .welcome-section {
            margin-bottom: 3rem;
            text-align: center;
        }
        
        .welcome-section h1 {
            font-size: 3rem;
            font-weight: 800;
            background: linear-gradient(135deg, #FFD700 0%, #FFA500 50%, #FF6B35 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1rem;
        }
        
        .welcome-section p {
            font-size: 1.2rem;
            color: rgba(255, 255, 255, 0.7);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }
        
        .stat-card {
            background: rgba(18, 18, 35, 0.8);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 215, 0, 0.2);
            border-radius: 16px;
            padding: 2rem;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(255, 215, 0, 0.1);
            border-color: rgba(255, 215, 0, 0.4);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(135deg, #FFD700 0%, #FFA500 100%);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            color: #FFD700;
            margin-bottom: 1rem;
        }
        
        .stat-title {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.7);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 800;
            color: #fff;
            margin-bottom: 0.5rem;
        }
        
        .stat-change {
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .positive { color: #2ed573; }
        .negative { color: #ff4757; }
        
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }
        
        .market-section, .activity-section {
            background: rgba(18, 18, 35, 0.8);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 215, 0, 0.2);
            border-radius: 16px;
            padding: 2rem;
        }
        
        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #FFD700;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .market-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .market-table th {
            color: rgba(255, 255, 255, 0.7);
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 1rem 0.5rem;
            border-bottom: 1px solid rgba(255, 215, 0, 0.1);
        }
        
        .market-table td {
            padding: 1rem 0.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            vertical-align: middle;
        }
        
        .market-table tr:hover {
            background: rgba(255, 215, 0, 0.05);
        }
        
        .crypto-symbol {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
        }
        
        .crypto-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: linear-gradient(135deg, #FFD700 0%, #FFA500 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: 800;
        }
        
        .price {
            font-weight: 700;
            font-size: 1.1rem;
        }
        
        .change {
            font-weight: 600;
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.9rem;
        }
        
        .change.positive {
            background: rgba(46, 213, 115, 0.1);
            color: #2ed573;
        }
        
        .change.negative {
            background: rgba(255, 71, 87, 0.1);
            color: #ff4757;
        }
        
        .activity-list {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            transition: background 0.2s ease;
        }
        
        .activity-item:hover {
            background: rgba(255, 215, 0, 0.05);
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }
        
        .activity-icon.deposit {
            background: rgba(46, 213, 115, 0.1);
            color: #2ed573;
        }
        
        .activity-icon.withdrawal {
            background: rgba(255, 71, 87, 0.1);
            color: #ff4757;
        }
        
        .activity-icon.trade {
            background: rgba(255, 215, 0, 0.1);
            color: #FFD700;
        }
        
        .activity-details {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }
        
        .activity-subtitle {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.6);
        }
        
        .activity-amount {
            font-weight: 700;
            text-align: right;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 3rem;
        }
        
        .action-btn {
            background: linear-gradient(135deg, #FFD700 0%, #FFA500 100%);
            border: none;
            color: #000;
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        
        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(255, 215, 0, 0.3);
        }
        
        .chart-container {
            grid-column: 1 / -1;
            background: rgba(18, 18, 35, 0.8);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 215, 0, 0.2);
            border-radius: 16px;
            padding: 2rem;
            margin-top: 2rem;
        }
        
        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
            
            .navbar-nav {
                display: none;
            }
        }
        
        @media (max-width: 768px) {
            .dashboard-container {
                padding: 1rem;
            }
            
            .welcome-section h1 {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
                grid-template-columns: 1fr;
            }
        }
        
        .loading {
            text-align: center;
            color: rgba(255, 255, 255, 0.6);
            padding: 2rem;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid rgba(255, 215, 0, 0.1);
            border-left: 4px solid #FFD700;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="navbar-brand">
            <i class="fas fa-coins"></i>
            BINANCE PRO
        </div>
        <ul class="navbar-nav">
            <li><a href="index.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
            <li><a href="trade.php"><i class="fas fa-chart-line"></i> Trade</a></li>
            <li><a href="wallet.php"><i class="fas fa-wallet"></i> Wallet</a></li>
            <li><a href="portfolio.php"><i class="fas fa-briefcase"></i> Portfolio</a></li>
        </ul>
        <div class="user-menu">
            <span class="user-info">
                <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($user['username']); ?>
            </span>
            <button class="logout-btn" onclick="window.location.href='logout.php'">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </div>
    </nav>
    
    <div class="dashboard-container">
        <div class="welcome-section">
            <h1>Welcome Back, <?php echo htmlspecialchars($user['username']); ?>!</h1>
            <p>Your professional crypto trading dashboard</p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-wallet"></i></div>
                <div class="stat-title">Total Portfolio</div>
                <div class="stat-value">$<?php echo number_format($total_balance * 50000, 2); ?></div>
                <div class="stat-change positive"><i class="fas fa-arrow-up"></i> +12.5%</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-coins"></i></div>
                <div class="stat-title">Total Assets</div>
                <div class="stat-value"><?php echo number_format($total_balance, 8); ?> BTC</div>
                <div class="stat-change positive"><i class="fas fa-arrow-up"></i> +8.2%</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                <div class="stat-title">24h P&L</div>
                <div class="stat-value">$2,450.00</div>
                <div class="stat-change positive"><i class="fas fa-arrow-up"></i> +5.7%</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-exchange-alt"></i></div>
                <div class="stat-title">Active Orders</div>
                <div class="stat-value"><?php echo count($orders); ?></div>
                <div class="stat-change"><i class="fas fa-clock"></i> Pending</div>
            </div>
        </div>
        
        <div class="content-grid">
            <div class="market-section">
                <h2 class="section-title">
                    <i class="fas fa-chart-bar"></i>
                    Live Market Prices
                </h2>
                <div class="loading" id="market-loading">
                    <div class="spinner"></div>
                    Loading market data...
    </div>
                <table class="market-table" id="market-table" style="display: none;">
            <thead>
                <tr>
                            <th>Asset</th>
                            <th>Price</th>
                    <th>24h Change</th>
                </tr>
            </thead>
            <tbody id="market-data"></tbody>
        </table>
    </div>
            
            <div class="activity-section">
                <h2 class="section-title">
                    <i class="fas fa-history"></i>
                    Recent Activity
                </h2>
                <div class="activity-list">
                    <?php if (empty($transactions) && empty($orders)): ?>
                        <div style="text-align: center; color: rgba(255,255,255,0.6); padding: 2rem;">
                            <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                            <p>No recent activity found</p>
                        </div>
                    <?php else: ?>
                        <?php foreach (array_slice(array_merge($transactions, $orders), 0, 8) as $item): ?>
                            <div class="activity-item">
                                <?php if (isset($item['type']) && in_array($item['type'], ['deposit', 'withdrawal'])): ?>
                                    <div class="activity-icon <?php echo $item['type']; ?>">
                                        <i class="fas fa-<?php echo $item['type'] === 'deposit' ? 'arrow-down' : 'arrow-up'; ?>"></i>
                                    </div>
                                    <div class="activity-details">
                                        <div class="activity-title"><?php echo ucfirst($item['type']); ?></div>
                                        <div class="activity-subtitle"><?php echo $item['currency']; ?> • <?php echo date('M j, Y', strtotime($item['created_at'])); ?></div>
                                    </div>
                                    <div class="activity-amount <?php echo $item['type'] === 'deposit' ? 'positive' : 'negative'; ?>">
                                        <?php echo $item['type'] === 'deposit' ? '+' : '-'; ?><?php echo number_format($item['amount'], 8); ?> <?php echo $item['currency']; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="activity-icon trade">
                                        <i class="fas fa-exchange-alt"></i>
                                    </div>
                                    <div class="activity-details">
                                        <div class="activity-title"><?php echo ucfirst($item['side']); ?> Order</div>
                                        <div class="activity-subtitle"><?php echo $item['pair']; ?> • <?php echo date('M j, Y', strtotime($item['created_at'])); ?></div>
                                    </div>
                                    <div class="activity-amount">
                                        <?php echo number_format($item['amount'], 8); ?> <?php echo explode('/', $item['pair'])[0]; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="chart-container">
            <h2 class="section-title">
                <i class="fas fa-chart-area"></i>
                Portfolio Performance
            </h2>
            <canvas id="portfolioChart" width="400" height="100"></canvas>
        </div>
        
        <div class="quick-actions">
            <a href="trade.php" class="action-btn">
                <i class="fas fa-chart-line"></i> Start Trading
            </a>
            <a href="wallet.php" class="action-btn">
                <i class="fas fa-plus"></i> Deposit Funds
            </a>
            <a href="portfolio.php" class="action-btn">
                <i class="fas fa-eye"></i> View Portfolio
            </a>
        </div>
    </div>
    
    <script>
        // Fetch and display market data
        async function fetchMarketData() {
            const apiKey = 'CG-okNuw6BnPDRHVKmdyGB2BQP4';
            const url = 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&ids=bitcoin,ethereum,binancecoin&order=market_cap_desc&per_page=3&page=1&sparkline=false&price_change_percentage=24h';
            
            try {
                const response = await fetch(url, {
                    headers: {
                        'Accept': 'application/json',
                        'x-cg-api-key': apiKey
                    }
                });
                const data = await response.json();
                
                const tbody = document.getElementById('market-data');
                tbody.innerHTML = '';
                
                data.forEach(coin => {
                    const row = document.createElement('tr');
                    const changeClass = coin.price_change_percentage_24h >= 0 ? 'positive' : 'negative';
                    const changeIcon = coin.price_change_percentage_24h >= 0 ? 'arrow-up' : 'arrow-down';
                    
                    row.innerHTML = `
                        <td>
                            <div class="crypto-symbol">
                                <div class="crypto-icon">${coin.symbol.charAt(0).toUpperCase()}</div>
                                ${coin.symbol.toUpperCase()}
                            </div>
                        </td>
                        <td class="price">$${coin.current_price.toLocaleString()}</td>
                        <td>
                            <span class="change ${changeClass}">
                                <i class="fas fa-${changeIcon}"></i>
                                ${Math.abs(coin.price_change_percentage_24h).toFixed(2)}%
                            </span>
                        </td>
                    `;
                    tbody.appendChild(row);
                });
                
                document.getElementById('market-loading').style.display = 'none';
                document.getElementById('market-table').style.display = 'table';
                
            } catch (error) {
                console.error('Error fetching market data:', error);
                document.getElementById('market-loading').innerHTML = '<i class="fas fa-exclamation-triangle"></i> Failed to load market data';
            }
        }
        
        // Initialize portfolio chart
        function initPortfolioChart() {
            const ctx = document.getElementById('portfolioChart').getContext('2d');
            
            // Generate sample data
            const days = 30;
            const data = [];
            const labels = [];
            let value = 10000;
            
            for (let i = days; i >= 0; i--) {
                const date = new Date();
                date.setDate(date.getDate() - i);
                labels.push(date.toLocaleDateString());
                
                value += (Math.random() - 0.5) * 1000;
                data.push(value);
            }
            
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Portfolio Value (USD)',
                        data: data,
                        borderColor: '#FFD700',
                        backgroundColor: 'rgba(255, 215, 0, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: '#FFD700',
                        pointBorderColor: '#FFA500',
                        pointBorderWidth: 2,
                        pointRadius: 0,
                        pointHoverRadius: 8,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                color: 'rgba(255, 215, 0, 0.1)',
                                borderColor: 'rgba(255, 215, 0, 0.2)'
                            },
                            ticks: {
                                color: 'rgba(255, 255, 255, 0.7)',
                                maxTicksLimit: 7
                            }
                        },
                        y: {
                            grid: {
                                color: 'rgba(255, 215, 0, 0.1)',
                                borderColor: 'rgba(255, 215, 0, 0.2)'
                            },
                            ticks: {
                                color: 'rgba(255, 255, 255, 0.7)',
                                callback: function(value) {
                                    return '$' + value.toLocaleString();
                                }
                            }
                        }
                    },
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    }
                }
            });
        }
        
        // Initialize everything
        document.addEventListener('DOMContentLoaded', function() {
        fetchMarketData();
            initPortfolioChart();
            
            // Update market data every minute
            setInterval(fetchMarketData, 60000);
        });
    </script>
</body>
</html>