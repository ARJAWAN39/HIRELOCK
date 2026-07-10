    // Enhanced landing.js
    document.addEventListener('DOMContentLoaded', function() {
      // Lottie Animation
      const lottieContainer = document.getElementById('lottie-ai');
      
      // Load real Lottie file from assets/animations folder
      fetch('assets/animations/ai-scan.json')
        .then(response => response.json())
        .then(animationData => {
          const anim = lottie.loadAnimation({
            container: lottieContainer,
            renderer: 'svg',
            loop: true,
            autoplay: true,
            animationData: animationData,
            rendererSettings: {
              preserveAspectRatio: 'xMidYMid meet'
            }
          });

          anim.setSpeed(1);
        })
        .catch(err => console.error("Failed to load Lottie animation:", err));


      // Scroll animations for sections
      const observerOptions = {
        threshold: 0.1,
        rootMargin: '0px 0px -50px 0px'
      };

      const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            entry.target.classList.add('animate-fade-in-up');
          }
        });
      }, observerOptions);

      // Observe all sections
      document.querySelectorAll('section').forEach(section => {
        observer.observe(section);
      });

      // Smooth scrolling for anchor links
      document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
          const href = this.getAttribute('href');
          
          if (href === '#') return;
          
          e.preventDefault();
          const targetElement = document.querySelector(href);
          
          if (targetElement) {
            window.scrollTo({
              top: targetElement.offsetTop - 80,
              behavior: 'smooth'
            });
          }
        });
      });
    });