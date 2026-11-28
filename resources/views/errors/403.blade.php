<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>403 - Acceso Restringido | GS Sistemas</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    
    body {
      background: linear-gradient(135deg, #f2f7fa 0%, #e6eff6 100%);
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 20px;
      color: #022a3e;
    }
    
    .container {
      max-width: 800px;
      width: 100%;
      background-color: white;
      border-radius: 20px;
      box-shadow: 0 10px 30px rgba(2, 67, 100, 0.15);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      animation: fadeIn 0.6s ease-out;
    }
    
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(15px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .header {
      background: linear-gradient(to right, #024364, #2c749a);
      color: white;
      padding: 20px 30px;
      text-align: center;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 15px;
    }
    
    .logo-container {
      display: flex;
      align-items: center;
      gap: 15px;
    }
    
    .logo {
      height: 60px;
      width: auto;
    }
    
    .header-text {
      flex: 1;
      text-align: center;
    }
    
    .header h1 {
      font-size: 2.8rem;
      margin-bottom: 5px;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 12px;
    }
    
    .header p {
      font-size: 1.1rem;
      opacity: 0.9;
    }
    
    .content {
      padding: 30px;
      display: flex;
      flex-wrap: wrap;
      gap: 30px;
      align-items: center;
    }
    
    .illustration {
      flex: 1;
      min-width: 250px;
      display: flex;
      justify-content: center;
      align-items: center;
    }
    
    .robot {
      width: 180px;
      height: 180px;
      position: relative;
    }
    
    .robot-head {
      width: 120px;
      height: 100px;
      background: #024364;
      border-radius: 50px 50px 30px 30px;
      position: relative;
      margin: 0 auto;
      box-shadow: 0 4px 12px rgba(2, 67, 100, 0.2);
    }
    
    .robot-eyes {
      display: flex;
      justify-content: center;
      gap: 25px;
      position: absolute;
      top: 30px;
      width: 100%;
    }
    
    .robot-eye {
      width: 20px;
      height: 20px;
      background-color: white;
      border-radius: 50%;
      display: flex;
      justify-content: center;
      align-items: center;
      animation: blink 3s infinite;
    }
    
    @keyframes blink {
      0%, 45%, 55%, 100% { height: 20px; }
      50% { height: 4px; }
    }
    
    .robot-pupil {
      width: 10px;
      height: 10px;
      background-color: #022a3e;
      border-radius: 50%;
    }
    
    .robot-mouth {
      width: 50px;
      height: 8px;
      background-color: #ff6b6b;
      border-radius: 4px;
      position: absolute;
      bottom: 20px;
      left: 50%;
      transform: translateX(-50%);
      transition: all 0.3s ease;
    }
    
    .robot-body {
      width: 150px;
      height: 100px;
      background: #024364;
      border-radius: 15px;
      margin: 8px auto 0;
      position: relative;
      box-shadow: 0 4px 12px rgba(2, 67, 100, 0.2);
    }
    
    .robot-arm {
      position: absolute;
      width: 25px;
      height: 70px;
      background: #033852;
      border-radius: 12px;
      top: 8px;
    }
    
    .arm-left {
      left: -20px;
      transform: rotate(30deg);
    }
    
    .arm-right {
      right: -20px;
      transform: rotate(-30deg);
    }
    
    .message {
      flex: 1;
      min-width: 300px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    
    .message h2 {
      font-size: 1.8rem;
      color: #024364;
      margin-bottom: 15px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .message p {
      font-size: 1.05rem;
      line-height: 1.5;
      margin-bottom: 12px;
      color: #033852;
    }
    
    .reasons {
      background-color: #f2f7fa;
      border-left: 4px solid #024364;
      padding: 15px;
      border-radius: 0 8px 8px 0;
      margin: 15px 0;
    }
    
    .reasons h3 {
      color: #024364;
      margin-bottom: 8px;
      font-size: 1.1rem;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .reasons ul {
      padding-left: 20px;
      font-size: 0.95rem;
    }
    
    .reasons li {
      margin-bottom: 6px;
      color: #2c749a;
    }
    
    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      margin-top: 20px;
    }
    
    .btn {
      padding: 12px 24px;
      border-radius: 50px;
      font-weight: 600;
      font-size: 0.95rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      cursor: pointer;
      transition: all 0.3s ease;
      text-decoration: none;
      border: none;
      flex: 1;
      min-width: 160px;
    }
    
    .btn-primary {
      background: linear-gradient(to right, #024364, #2c749a);
      color: white;
      box-shadow: 0 4px 12px rgba(2, 67, 100, 0.25);
    }
    
    .btn-secondary {
      background-color: white;
      color: #024364;
      border: 2px solid #024364;
    }
    
    .btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
    }
    
    .btn-primary:hover {
      background: linear-gradient(to right, #033852, #024364);
    }
    
    .btn-secondary:hover {
      background-color: #e6eff6;
    }
    
    .footer {
      background-color: #f8f9fa;
      padding: 15px 30px;
      text-align: center;
      border-top: 1px solid #e6eff6;
      color: #2c749a;
      font-size: 0.85rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
    }
    
    .footer-links {
      display: flex;
      gap: 15px;
    }
    
    .footer a {
      color: #024364;
      text-decoration: none;
      font-weight: 500;
    }
    
    .footer a:hover {
      text-decoration: underline;
    }
    
    .security-note {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-top: 15px;
      padding: 12px;
      background-color: #fff8e1;
      border-radius: 8px;
      border-left: 4px solid #ffc107;
      font-size: 0.9rem;
    }
    
    @media (max-width: 768px) {
      .content {
        flex-direction: column;
        padding: 25px;
        gap: 25px;
      }
      
      .header {
        flex-direction: column;
        text-align: center;
        padding: 15px;
      }
      
      .header h1 {
        font-size: 2.2rem;
      }
      
      .logo-container {
        justify-content: center;
      }
      
      .footer {
        flex-direction: column;
        text-align: center;
        padding: 15px;
      }
      
      .footer-links {
        justify-content: center;
      }
      
      .btn {
        min-width: 140px;
      }
    }
    
    @media (max-width: 480px) {
      .container {
        border-radius: 15px;
      }
      
      .header h1 {
        font-size: 1.8rem;
      }
      
      .message h2 {
        font-size: 1.5rem;
      }
      
      .actions {
        flex-direction: column;
      }
      
      .btn {
        width: 100%;
      }
      
      .robot {
        width: 150px;
        height: 150px;
      }
      
      .robot-head {
        width: 100px;
        height: 85px;
      }
      
      .robot-body {
        width: 130px;
        height: 85px;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="logo-container">
        <img src="/images/GS_BLANCO_BG.png" class="logo" alt="Logo GS Sistemas" />
      </div>
      <div class="header-text">
        <h1><i class="fas fa-shield-alt"></i> 403 <i class="fas fa-lock"></i></h1>
        <p>Acceso restringido - GS Sistemas</p>
      </div>
      <div style="width: 40px;"></div> <!-- Espacio para equilibrar -->
    </div>
    
    <div class="content">
      <div class="illustration">
        <div class="robot">
          <div class="robot-head">
            <div class="robot-eyes">
              <div class="robot-eye">
                <div class="robot-pupil"></div>
              </div>
              <div class="robot-eye">
                <div class="robot-pupil"></div>
              </div>
            </div>
            <div class="robot-mouth"></div>
          </div>
          <div class="robot-body">
            <div class="robot-arm arm-left"></div>
            <div class="robot-arm arm-right"></div>
          </div>
        </div>
      </div>
      
      <div class="message">
        <h2><i class="fas fa-exclamation-triangle"></i> ¡Acceso Denegado!</h2>
        <p>No tienes permisos para acceder a este recurso. </p>
        
        <div class="reasons">
          <h3><i class="fas fa-search"></i> Posibles causas:</h3>
          <ul>
            <li>No tienes los permisos necesarios</li>
            <li>La sesión puede haber expirado</li>
          </ul>
        </div>
        
        <div class="actions">
          <a href="{{ route('dashboard') }}" class="btn btn-primary">
            <i class="fas fa-home"></i> Dashboard
          </a>
          <button onclick="location.reload()" class="btn btn-secondary">
            <i class="fas fa-redo"></i> Reintentar
          </button>
        </div>
        
        <div class="security-note">
          <i class="fas fa-shield-alt"></i>
          <div>
            <strong>¿Es un error?</strong> Contacta a soporte: 
            <a href="mailto:soporte@gssistemas.com">soporte@gestionsegura.com.ec</a>
          </div>
        </div>
      </div>
    </div>
    
    <div class="footer">
      <div>© 2026 GS - TI</div>
    </div>
  </div>

  <script>
    // Interactividad del robot
    document.addEventListener('DOMContentLoaded', function() {
      const robot = document.querySelector('.robot');
      const robotEye = document.querySelectorAll('.robot-eye');
      const robotMouth = document.querySelector('.robot-mouth');
      
      // Ojos siguen cursor
      document.addEventListener('mousemove', function(e) {
        robotEye.forEach(eye => {
          const pupil = eye.querySelector('.robot-pupil');
          const eyeRect = eye.getBoundingClientRect();
          const eyeCenterX = eyeRect.left + eyeRect.width / 2;
          const eyeCenterY = eyeRect.top + eyeRect.height / 2;
          
          const deltaX = e.clientX - eyeCenterX;
          const deltaY = e.clientY - eyeCenterY;
          
          const distance = Math.min(Math.sqrt(deltaX * deltaX + deltaY * deltaY), 6);
          const angle = Math.atan2(deltaY, deltaX);
          
          const moveX = Math.cos(angle) * distance;
          const moveY = Math.sin(angle) * distance;
          
          pupil.style.transform = `translate(${moveX}px, ${moveY}px)`;
        });
        
        // Boca reacciona cerca del robot
        const robotRect = robot.getBoundingClientRect();
        const robotCenterX = robotRect.left + robotRect.width / 2;
        const robotCenterY = robotRect.top + robotRect.height / 2;
        
        const distanceToRobot = Math.sqrt(
          Math.pow(e.clientX - robotCenterX, 2) + 
          Math.pow(e.clientY - robotCenterY, 2)
        );
        
        if (distanceToRobot < 120) {
          robotMouth.style.height = '15px';
          robotMouth.style.backgroundColor = '#ff4757';
        } else {
          robotMouth.style.height = '8px';
          robotMouth.style.backgroundColor = '#ff6b6b';
        }
      });
      
      // Animación botones
      const buttons = document.querySelectorAll('.btn');
      buttons.forEach(button => {
        button.addEventListener('click', function() {
          this.style.transform = 'scale(0.95)';
          setTimeout(() => {
            this.style.transform = '';
          }, 200);
        });
      });
      
      // Robot reacciona al hover
      robot.addEventListener('mouseenter', function() {
        this.style.transform = 'scale(1.05)';
      });
      
      robot.addEventListener('mouseleave', function() {
        this.style.transform = 'scale(1)';
      });
      
      // Efecto de carga
      setTimeout(() => {
        document.querySelector('.container').style.animation = 'none';
      }, 600);
    });
  </script>
</body>
</html>