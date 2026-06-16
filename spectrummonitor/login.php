<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Spectrum Monitor - Login</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', 'Courier New', monospace;
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .login-container {
            background: rgba(10, 14, 39, 0.9);
            border-radius: 20px;
            padding: 40px;
            width: 100%;
            max-width: 400px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            box-shadow: 0 0 30px rgba(0, 255, 157, 0.1);
        }

        h1 {
            color: #00ff9d;
            text-align: center;
            margin-bottom: 10px;
            font-size: 1.8rem;
        }

        .subtitle {
            text-align: center;
            color: #888;
            margin-bottom: 30px;
            font-size: 0.9rem;
        }

        .input-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            color: #00ff9d;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        input {
            width: 100%;
            padding: 12px 15px;
            background: rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(0, 255, 157, 0.3);
            border-radius: 10px;
            color: #00ff9d;
            font-size: 1rem;
            transition: all 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #00ff9d;
            box-shadow: 0 0 10px rgba(0, 255, 157, 0.3);
        }

        button {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            border: none;
            border-radius: 10px;
            color: #0a0e27;
            font-size: 1rem;
            font-weight: bold;
            cursor: pointer;
            transition: transform 0.2s;
        }

        button:hover {
            transform: scale(0.98);
        }

        .error {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            border-radius: 10px;
            padding: 10px;
            margin-bottom: 20px;
            color: #ff4444;
            text-align: center;
            display: none;
        }

        .demo-info {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid rgba(0, 255, 157, 0.2);
            font-size: 0.8rem;
            color: #666;
        }

        .demo-info p {
            margin: 5px 0;
        }

        .demo-info strong {
            color: #00ff9d;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h1>📡 SPECTRUM MONITOR</h1>
        <div class="subtitle">RF Interference Detection System</div>
        
        <div id="errorMsg" class="error"></div>
        
        <form id="loginForm">
            <div class="input-group">
                <label>Username</label>
                <input type="text" id="username" placeholder="Enter username" autocomplete="off">
            </div>
            <div class="input-group">
                <label>Password</label>
                <input type="password" id="password" placeholder="Enter password">
            </div>
            <button type="submit">🔓 LOGIN</button>
        </form>
        
        <div class="demo-info">
            <p><strong>Demo Credentials:</strong></p>
            <p>Admin: admin / admin123</p>
            <p>Operator: operator / operator123</p>
            <p>Viewer: viewer / viewer123</p>
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            
            const response = await fetch('auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ username, password, action: 'login' })
            });
            
            const data = await response.json();
            
            if (data.status === 'success') {
                window.location.href = 'dashboard.php';
            } else {
                const errorDiv = document.getElementById('errorMsg');
                errorDiv.textContent = data.message || 'Login failed';
                errorDiv.style.display = 'block';
            }
        });
    </script>
</body>
</html>