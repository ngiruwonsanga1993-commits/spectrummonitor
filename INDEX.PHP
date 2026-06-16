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
            background: #0a0e27;
            color: #00ff9d;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* ---------- BACKGROUND IMAGE SLIDER ---------- */
        .bg-slider {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -2;
            overflow: hidden;
        }

        .slide {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-size: cover;
            background-position: center;
            opacity: 0;
            transition: opacity 1.5s ease-in-out;
            /* Ken Burns / slow panning effect */
            animation: pan 20s ease-in-out infinite alternate;
            transform: scale(1.05);
        }

        .slide.active {
            opacity: 1;
            z-index: 1;
        }

        @keyframes pan {
            0% {
                transform: scale(1.05) translateX(0);
            }
            100% {
                transform: scale(1.1) translateX(3%);
            }
        }

        /* Overlay to darken the background for better text readability */
        .bg-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(10, 14, 39, 0.7);
            z-index: -1;
        }

        /* Subtle particle effect (reduced opacity) */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            pointer-events: none;
        }

        .particle {
            position: absolute;
            background: rgba(0, 255, 157, 0.15);
            border-radius: 50%;
            animation: float linear infinite;
        }

        @keyframes float {
            0% { transform: translateY(100vh) rotate(0deg); opacity: 0; }
            10% { opacity: 0.5; }
            90% { opacity: 0.5; }
            100% { transform: translateY(-100vh) rotate(360deg); opacity: 0; }
        }

        /* Container and content styles (unchanged except background) */
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
            position: relative;
            z-index: 2;
        }

        /* Navigation, cards, etc. (same as before) */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 25px;
            background: rgba(10, 14, 39, 0.85);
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

        /* Stats, Features, How it works, etc. (exactly as before) */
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

<!-- ========== BACKGROUND IMAGE SLIDER ========== -->
<div class="bg-slider" id="bgSlider"></div>
<div class="bg-overlay"></div>
<div class="particles" id="particles"></div>

<div class="container">
    <!-- Navigation (same as before) -->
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
        <h1>IoT & Machine Learning-Based Wireless Spectrum Monitoring</h1>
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

    <!-- Live Stats (same) -->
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

    <!-- Features, How It Works, etc. (unchanged) -->
    <section id="features">
        <h2 class="section-title reveal">🚀 Key Features</h2>
        <div class="features-grid">
            <div class="feature-card reveal">
                <div class="feature-icon">📶</div>
                <h3>Multi-Band Scanning</h3>
                <p>Scan WiFi 2.4GHz, BLE, and NRF24L01 bands simultaneously for complete spectrum awareness</p>
            </div>
            <div class="feature-card reveal">
                <div class="feature-icon">🤖</div>
                <h3>AI Threat Detection</h3>
                <p>Machine learning models identify RF channel activity, spoofing, and interference patterns in real-time</p>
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

    <section class="testimonials reveal">
        <h2 class="section-title">💬 What Users Say</h2>
        <div class="testimonial-grid">
            <div class="testimonial-card">
                <div class="testimonial-text">"The system successfully detected a rogue access point on the corporate network within minutes after deployment, demonstrating its effectiveness in real-time wireless monitoring and security threat detection."</div>
                <div class="testimonial-author">
                    <div class="author-avatar">EN</div>
                    <div>
                        <div class="author-name">Eugene</div>
                        <div class="author-title">Network Security Engineer</div>
                    </div>
                </div>
            </div>
            <div class="testimonial-card">
                <div class="testimonial-text">"The NRF24L01 enhances 2.4 GHz spectrum monitoring by detecting RF activity across multiple channels, making it useful for interference detection, wireless environment analysis, and supporting drone and security monitoring applications."</div>
                <div class="testimonial-author">
                    <div class="author-avatar">BM</div>
                    <div>
                        <div class="author-name">Beltrand</div>
                        <div class="author-title">Security Researcher</div>
                    </div>
                </div>
            </div>
            <div class="testimonial-card">
                <div class="testimonial-text">"Easy to deploy, beautiful dashboard, and accurate threat detection. Highly recommended!"</div>
                <div class="testimonial-author">
                    <div class="author-avatar">MR</div>
                    <div>
                        <div class="author-name">Emmanuel</div>
                        <div class="author-title">IoT Specialist</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="cta-section reveal">
        <h2>Ready to secure your spectrum?</h2>
        <p>Join the future of RF interference detection and monitoring</p>
        <?php if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true): ?>
            <a href="dashboard.php" class="btn btn-primary">📊 Go to Dashboard</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary">🚀 Get Started Now</a>
        <?php endif; ?>
    </section>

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
    // ========== BACKGROUND IMAGE SLIDER (CROSSFADE + PAN) ==========
    // Replace these image URLs with your own images
    const images = [
    "images/bg1.jpg",
    "images/bg2.jpg",
    "images/bg3.jpg",
    
];
 
    

    const bgSlider = document.getElementById('bgSlider');
    let currentIndex = 0;
    let slides = [];

    // Create slide divs
    images.forEach((src, idx) => {
        const slide = document.createElement('div');
        slide.className = 'slide';
        if (idx === 0) slide.classList.add('active');
        slide.style.backgroundImage = `url('${src}')`;
        bgSlider.appendChild(slide);
        slides.push(slide);
    });

    // Cycle through images every 8 seconds
    setInterval(() => {
        slides[currentIndex].classList.remove('active');
        currentIndex = (currentIndex + 1) % slides.length;
        slides[currentIndex].classList.add('active');
    }, 8000);

    // ========== PARTICLES (unchanged) ==========
    function createParticles() {
        const particlesContainer = document.getElementById('particles');
        const particleCount = 40;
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

    // Live stats (unchanged)
    async function fetchLiveStats() {
        try {
            const response = await fetch('api_spectrum.php?action=get_recent&limit=1');
            const data = await response.json();
            if (data.status === 'success' && data.data.length > 0) {
                const latest = data.data[0];
                document.getElementById('liveWifi').innerHTML = latest.wifi_devices || 0;
                document.getElementById('liveBle').innerHTML = latest.ble_devices || 0;
                document.getElementById('liveNrf').innerHTML = latest.nrf_devices_detected || 0;
                let threatLevel = latest.threat_level || 'LOW';
                let threatColor = '#00ff9d';
                if (threatLevel === 'HIGH') threatColor = '#ff8800';
                if (threatLevel === 'CRITICAL') threatColor = '#ff4444';
                const threatEl = document.getElementById('liveThreat');
                threatEl.innerHTML = threatLevel;
                threatEl.style.color = threatColor;
            }
        } catch(e) { console.error('Stats error:', e); }
    }
    fetchLiveStats();
    setInterval(fetchLiveStats, 10000);

    // Hover effect for stat cards
    document.querySelectorAll('.stat-card').forEach(card => {
        card.addEventListener('mouseenter', () => { card.style.transform = 'translateY(-5px)'; });
        card.addEventListener('mouseleave', () => { card.style.transform = 'translateY(0)'; });
    });

    // Smooth scroll
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
</script>
</body>
</html>