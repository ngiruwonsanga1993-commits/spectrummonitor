<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Spectrum Monitor | RF Interference Detection System</title>
    <meta name="description" content="Professional RF Spectrum Monitoring & Interference Detection System for ESP32 with NRF24L01 support">
    <meta name="keywords" content="spectrum monitor, RF interference, ESP32, NRF24L01, WiFi scanner, BLE scanner">
    <link rel="icon" type="image/png" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📡</text></svg>">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', 'Courier New', monospace;
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 100%);
            color: #00ff9d;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Animated Background */
        .bg-animation {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
        }

        .bg-animation::before {
            content: '';
            position: absolute;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(0,255,157,0.03) 1px, transparent 1px);
            background-size: 50px 50px;
            animation: bgMove 20s linear infinite;
        }

        @keyframes bgMove {
            0% { transform: translate(0, 0); }
            100% { transform: translate(50px, 50px); }
        }

        /* Floating particles */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
        }

        .particle {
            position: absolute;
            background: rgba(0, 255, 157, 0.2);
            border-radius: 50%;
            animation: float linear infinite;
        }

        @keyframes float {
            0% { transform: translateY(100vh) rotate(0deg); opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { transform: translateY(-100vh) rotate(360deg); opacity: 0; }
        }

        /* Container */
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
            position: relative;
            z-index: 1;
        }

        /* Navigation */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 25px;
            background: rgba(10, 14, 39, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            margin-bottom: 40px;
            position: sticky;
            top: 20px;
            z-index: 100;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo-icon {
            font-size: 2rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); text-shadow: 0 0 5px #00ff9d; }
            50% { transform: scale(1.05); text-shadow: 0 0 20px #00ff9d; }
        }

        .logo-text h1 {
            font-size: 1.5rem;
            letter-spacing: 2px;
        }

        .logo-text p {
            font-size: 0.7rem;
            color: #888;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            align-items: center;
        }

        .nav-links a {
            color: #00ff9d;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 10px;
            transition: all 0.3s;
            font-weight: 500;
        }

        .nav-links a:hover {
            background: rgba(0, 255, 157, 0.2);
            transform: translateY(-2px);
        }

        .login-btn {
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            color: #0a0e27 !important;
            font-weight: bold;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 255, 157, 0.3);
        }

        /* Hero Section */
        .hero {
            text-align: center;
            padding: 60px 20px;
            margin-bottom: 40px;
        }

        .hero h1 {
            font-size: 3.5rem;
            margin-bottom: 20px;
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .hero p {
            font-size: 1.2rem;
            color: #ccc;
            max-width: 600px;
            margin: 0 auto 30px;
        }

        .cta-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 30px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s;
            cursor: pointer;
            border: none;
            font-size: 1rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            color: #0a0e27;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 25px rgba(0, 255, 157, 0.4);
        }

        .btn-secondary {
            background: transparent;
            border: 2px solid #00ff9d;
            color: #00ff9d;
        }

        .btn-secondary:hover {
            background: rgba(0, 255, 157, 0.1);
            transform: translateY(-2px);
        }

        /* Stats Section */
        .stats-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 60px;
        }

        .stat-card {
            background: rgba(10, 14, 39, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            text-align: center;
            border: 1px solid rgba(0, 255, 157, 0.2);
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: #00ff9d;
            box-shadow: 0 5px 20px rgba(0, 255, 157, 0.1);
        }

        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #888;
            font-size: 0.9rem;
        }

        /* Features Section */
        .section-title {
            text-align: center;
            font-size: 2rem;
            margin-bottom: 40px;
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 3px;
            background: linear-gradient(90deg, transparent, #00ff9d, transparent);
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 60px;
        }

        .feature-card {
            background: rgba(10, 14, 39, 0.7);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            border: 1px solid rgba(0, 255, 157, 0.2);
            transition: all 0.3s;
            text-align: center;
        }

        .feature-card:hover {
            transform: translateY(-5px);
            border-color: #00ff9d;
        }

        .feature-icon {
            font-size: 3rem;
            margin-bottom: 20px;
        }

        .feature-card h3 {
            margin-bottom: 15px;
        }

        .feature-card p {
            color: #aaa;
            line-height: 1.6;
        }

        /* How It Works */
        .how-it-works {
            background: rgba(0, 255, 157, 0.05);
            border-radius: 30px;
            padding: 50px;
            margin-bottom: 60px;
        }

        .steps {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-top: 40px;
        }

        .step {
            text-align: center;
            position: relative;
        }

        .step-number {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            color: #0a0e27;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: bold;
            margin: 0 auto 20px;
        }

        .step h4 {
            margin-bottom: 10px;
        }

        .step p {
            color: #aaa;
            font-size: 0.9rem;
        }

        /* Tech Stack */
        .tech-stack {
            text-align: center;
            margin-bottom: 60px;
        }

        .tech-icons {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 30px;
            margin-top: 30px;
        }

        .tech-item {
            background: rgba(10, 14, 39, 0.7);
            border-radius: 15px;
            padding: 15px 25px;
            border: 1px solid rgba(0, 255, 157, 0.2);
        }

        .tech-item span {
            font-size: 1.2rem;
        }

        /* Testimonials */
        .testimonials {
            margin-bottom: 60px;
        }

        .testimonial-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .testimonial-card {
            background: rgba(10, 14, 39, 0.7);
            border-radius: 20px;
            padding: 25px;
            border: 1px solid rgba(0, 255, 157, 0.2);
        }

        .testimonial-text {
            font-style: italic;
            color: #ccc;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .author-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #0a0e27;
        }

        .author-name {
            font-weight: bold;
        }

        .author-title {
            font-size: 0.8rem;
            color: #888;
        }

        /* CTA Section */
        .cta-section {
            text-align: center;
            padding: 60px 40px;
            background: linear-gradient(135deg, rgba(0,255,157,0.1), rgba(0,204,125,0.05));
            border-radius: 30px;
            margin-bottom: 60px;
        }

        .cta-section h2 {
            margin-bottom: 20px;
        }

        .cta-section p {
            margin-bottom: 30px;
            color: #ccc;
        }

        /* Footer */
        .footer {
            text-align: center;
            padding: 30px;
            border-top: 1px solid rgba(0, 255, 157, 0.2);
            color: #666;
            font-size: 0.8rem;
        }

        .footer a {
            color: #00ff9d;
            text-decoration: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .navbar {
                flex-direction: column;
                gap: 15px;
            }
            .hero h1 {
                font-size: 2rem;
            }
            .hero p {
                font-size: 1rem;
            }
            .how-it-works {
                padding: 30px 20px;
            }
            .section-title {
                font-size: 1.5rem;
            }
        }

        /* Scroll Reveal Animation */
        .reveal {
            opacity: 0;
            transform: translateY(30px);
            transition: all 0.6s ease;
        }

        .reveal.active {
            opacity: 1;
            transform: translateY(0);
        }
    </style>
</head>
<body>
    <div class="bg-animation"></div>
    <div class="particles" id="particles"></div>

    <div class="container">
        <!-- Navigation -->
        <nav class="navbar">
            <div class="logo">
                <div class="logo-icon">📡</div>
                <div class="logo-text">
                    <h1>SPECTRUM MONITOR</h1>
                    <p>RF Interference Detection System</p>
                </div>
            </div>
            <div class="nav-links">
                <a href="#home">Home</a>
                <a href="#features">Features</a>
                <a href="#how-it-works">How It Works</a>
                <a href="#tech">Tech Stack</a>
                <?php if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true): ?>
                    <a href="dashboard.php" class="login-btn">📊 Dashboard</a>
                    <a href="logout.php">🚪 Logout</a>
                <?php else: ?>
                    <a href="login.php" class="login-btn">🔐 Login</a>
                <?php endif; ?>
            </div>
        </nav>

        <!-- Hero Section -->
        <section id="home" class="hero reveal">
            <h1>Professional RF Spectrum Monitoring</h1>
            <p>Real-time detection of WiFi, BLE, and NRF24L01 interference with AI-powered threat analysis</p>
            <div class="cta-buttons">
                <?php if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true): ?>
                    <a href="dashboard.php" class="btn btn-primary">📊 Go to Dashboard</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">🚀 Get Started</a>
                    <a href="#features" class="btn btn-secondary">Learn More</a>
                <?php endif; ?>
            </div>
        </section>

        <!-- Live Stats -->
        <div class="stats-section reveal">
            <div class="stat-card">
                <div class="stat-icon">📡</div>
                <div class="stat-number" id="liveWifi">--</div>
                <div class="stat-label">WiFi Networks</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">🔵</div>
                <div class="stat-number" id="liveBle">--</div>
                <div class="stat-label">BLE Devices</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📻</div>
                <div class="stat-number" id="liveNrf">--</div>
                <div class="stat-label">NRF24L01 Devices</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">⚠️</div>
                <div class="stat-number" id="liveThreat">--</div>
                <div class="stat-label">Active Threats</div>
            </div>
        </div>

        <!-- Features Section -->
        <section id="features">
            <h2 class="section-title reveal">🚀 Key Features</h2>
            <div class="features-grid">
                <div class="feature-card reveal">
                    <div class="feature-icon">📶</div>
                    <h3>Multi-Band Scanning</h3>
                    <p>Scan WiFi 2.4/5GHz, BLE, and NRF24L01 bands simultaneously for complete spectrum awareness</p>
                </div>
                <div class="feature-card reveal">
                    <div class="feature-icon">🤖</div>
                    <h3>AI Threat Detection</h3>
                    <p>Machine learning models identify RF jamming, spoofing, and interference patterns in real-time</p>
                </div>
                <div class="feature-card reveal">
                    <div class="feature-icon">📍</div>
                    <h3>GPS Tracking</h3>
                    <p>Geotag all detections with NEO-6M GPS for mobile deployment and threat mapping</p>
                </div>
                <div class="feature-card reveal">
                    <div class="feature-icon">📊</div>
                    <h3>Real-time Dashboard</h3>
                    <p>Beautiful web dashboard with live charts, maps, and instant alerts</p>
                </div>
                <div class="feature-card reveal">
                    <div class="feature-icon">🔔</div>
                    <h3>Instant Alerts</h3>
                    <p>Visual and audible alerts for immediate threat notification (LED + Buzzer)</p>
                </div>
                <div class="feature-card reveal">
                    <div class="feature-icon">📈</div>
                    <h3>Historical Analysis</h3>
                    <p>Store and analyze historical data to identify patterns and trends</p>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section id="how-it-works" class="how-it-works reveal">
            <h2 class="section-title">🔧 How It Works</h2>
            <div class="steps">
                <div class="step">
                    <div class="step-number">1</div>
                    <h4>Hardware Setup</h4>
                    <p>ESP32 with NRF24L01, DHT11, GPS module, and LED indicators</p>
                </div>
                <div class="step">
                    <div class="step-number">2</div>
                    <h4>Spectrum Scanning</h4>
                    <p>Continuously scans WiFi, BLE, and NRF24L01 spectrum</p>
                </div>
                <div class="step">
                    <div class="step-number">3</div>
                    <h4>AI Analysis</h4>
                    <p>ML model analyzes patterns and detects threats</p>
                </div>
                <div class="step">
                    <div class="step-number">4</div>
                    <h4>Visualization</h4>
                    <p>Real-time dashboard displays threats and generates alerts</p>
                </div>
            </div>
        </section>

        <!-- Tech Stack -->
        <section id="tech" class="tech-stack reveal">
            <h2 class="section-title">🛠️ Technology Stack</h2>
            <div class="tech-icons">
                <div class="tech-item"><span>⚡ ESP32</span></div>
                <div class="tech-item"><span>📡 NRF24L01</span></div>
                <div class="tech-item"><span>🔵 BLE</span></div>
                <div class="tech-item"><span>📶 WiFi</span></div>
                <div class="tech-item"><span>📍 GPS</span></div>
                <div class="tech-item"><span>🌡️ DHT11</span></div>
                <div class="tech-item"><span>🐘 PHP</span></div>
                <div class="tech-item"><span>🗄️ MySQL</span></div>
                <div class="tech-item"><span>🐍 Python/ML</span></div>
                <div class="tech-item"><span>📊 Chart.js</span></div>
            </div>
        </section>

        <!-- Testimonials -->
        <section class="testimonials reveal">
            <h2 class="section-title">💬 What Users Say</h2>
            <div class="testimonial-grid">
                <div class="testimonial-card">
                    <div class="testimonial-text">"This system helped us identify a rogue access point in our corporate network within minutes of deployment!"</div>
                    <div class="testimonial-author">
                        <div class="author-avatar">JD</div>
                        <div>
                            <div class="author-name">Kalisa</div>
                            <div class="author-title">Network Security Engineer</div>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card">
                    <div class="testimonial-text">"The NRF24L01 detection is a game-changer for drone detection and security applications."</div>
                    <div class="testimonial-author">
                        <div class="author-avatar">JS</div>
                        <div>
                            <div class="author-name">Kigeli</div>
                            <div class="author-title">Security Researcher</div>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card">
                    <div class="testimonial-text">"Easy to deploy, beautiful dashboard, and accurate threat detection. Highly recommended!"</div>
                    <div class="testimonial-author">
                        <div class="author-avatar">MR</div>
                        <div>
                            <div class="author-name">Gisa
                        </div>
                            <div class="author-title">IoT Specialist</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- CTA Section -->
        <section class="cta-section reveal">
            <h2>Ready to secure your spectrum?</h2>
            <p>Join the future of RF interference detection and monitoring</p>
            <?php if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true): ?>
                <a href="dashboard.php" class="btn btn-primary">📊 Go to Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-primary">🚀 Get Started Now</a>
            <?php endif; ?>
        </section>

        <!-- Footer -->
        <footer class="footer">
            <p>&copy; 2026 Spectrum Monitor | Professional RF Interference Detection System</p>
            <p style="margin-top: 10px;">
                <a href="#">Privacy Policy</a> | 
                <a href="#">Terms of Service</a> | 
                <a href="#">Documentation</a> |
                <a href="#">GitHub</a>
            </p>
        </footer>
    </div>

    <script>
        // Create floating particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            const particleCount = 50;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.classList.add('particle');
                const size = Math.random() * 5 + 2;
                particle.style.width = size + 'px';
                particle.style.height = size + 'px';
                particle.style.left = Math.random() * 100 + '%';
                particle.style.animationDuration = Math.random() * 10 + 10 + 's';
                particle.style.animationDelay = Math.random() * 10 + 's';
                particlesContainer.appendChild(particle);
            }
        }
        
        createParticles();
        
        // Scroll reveal animation
        function reveal() {
            const reveals = document.querySelectorAll('.reveal');
            for (let i = 0; i < reveals.length; i++) {
                const windowHeight = window.innerHeight;
                const elementTop = reveals[i].getBoundingClientRect().top;
                const elementVisible = 100;
                if (elementTop < windowHeight - elementVisible) {
                    reveals[i].classList.add('active');
                }
            }
        }
        
        window.addEventListener('scroll', reveal);
        reveal();
        
        // Fetch live stats
        async function fetchLiveStats() {
            try {
                const response = await fetch('api_spectrum.php?action=get_recent&limit=1');
                const data = await response.json();
                
                if (data.status === 'success' && data.data.length > 0) {
                    const latest = data.data[0];
                    document.getElementById('liveWifi').innerHTML = latest.wifi_devices || 0;
                    document.getElementById('liveBle').innerHTML = latest.ble_devices || 0;
                    document.getElementById('liveNrf').innerHTML = latest.nrf_devices_detected || 0;
                    
                    let threatLevel = latest.threat_level6 || 'LOW';
                    let threatColor = '#00ff9d';
                    if (threatLevel === 'HIGH') threatColor = '#ff8800';
                    if (threatLevel === 'CRITICAL') threatColor = '#ff4444';
                    
                    const threatEl = document.getElementById('liveThreat');
                    threatEl.innerHTML = threatLevel;
                    threatEl.style.color = threatColor;
                }
            } catch(e) {
                console.error('Stats error:', e);
            }
        }
        
        // Fetch stats every 10 seconds
        fetchLiveStats();
        setInterval(fetchLiveStats, 10000);
        
        // Animate stat numbers on hover
        document.querySelectorAll('.stat-card').forEach(card => {
            card.addEventListener('mouseenter', () => {
                card.style.transform = 'translateY(-5px)';
            });
            card.addEventListener('mouseleave', () => {
                card.style.transform = 'translateY(0)';
            });
        });
        
        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
        
        // Typing animation for hero
        const heroText = "Professional RF Spectrum Monitoring";
        let i = 0;
        const heroH1 = document.querySelector('.hero h1');
        if (heroH1 && !heroH1.innerHTML.includes('Professional')) {
            heroH1.style.opacity = '0';
            function typeWriter() {
                if (i < heroText.length) {
                    heroH1.innerHTML += heroText.charAt(i);
                    i++;
                    setTimeout(typeWriter, 50);
                } else {
                    heroH1.style.opacity = '1';
                }
            }
            heroH1.innerHTML = '';
            typeWriter();
        }
    </script>
</body>
</html>