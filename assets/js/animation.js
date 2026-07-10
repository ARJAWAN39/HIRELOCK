// GSAP Animations for HIRELOCK
document.addEventListener('DOMContentLoaded', function() {
  // Register GSAP plugins
  if (typeof gsap !== 'undefined' && gsap.registerPlugin) {
    gsap.registerPlugin(ScrollTrigger);
  }

  // Hero section animations
  const heroTimeline = gsap.timeline();
  
  heroTimeline
    .from('.hero-title', {
      duration: 1.2,
      y: 50,
      opacity: 0,
      ease: 'power3.out'
    })
    .from('.hero-subtitle', {
      duration: 1,
      y: 30,
      opacity: 0,
      ease: 'power2.out'
    }, '-=0.5')
    .from('.hero-buttons', {
      duration: 0.8,
      y: 20,
      opacity: 0,
      ease: 'power2.out'
    }, '-=0.3')
    .from('.hero-stats > div', {
      duration: 0.6,
      y: 20,
      opacity: 0,
      stagger: 0.1,
      ease: 'power2.out'
    }, '-=0.2');

  // Feature cards animation
  gsap.utils.toArray('.feature-card').forEach((card, index) => {
    gsap.from(card, {
      scrollTrigger: {
        trigger: card,
        start: 'top 85%',
        toggleActions: 'play none none reverse'
      },
      y: 40,
      opacity: 0,
      duration: 0.8,
      delay: index * 0.1,
      ease: 'power2.out'
    });
  });

  // Module cards animation
  gsap.utils.toArray('.module-card').forEach((card, index) => {
    gsap.from(card, {
      scrollTrigger: {
        trigger: card,
        start: 'top 90%',
        toggleActions: 'play none none reverse'
      },
      y: 30,
      opacity: 0,
      duration: 0.6,
      delay: index * 0.08,
      ease: 'power2.out'
    });
  });

  // Stats counter animation
  const stats = document.querySelectorAll('.stat-number');
  if (stats.length > 0) {
    stats.forEach(stat => {
      const target = parseInt(stat.textContent.replace('%', '').replace('+', ''));
      const obj = { value: 0 };
      
      ScrollTrigger.create({
        trigger: stat,
        start: 'top 80%',
        onEnter: () => {
          gsap.to(obj, {
            value: target,
            duration: 2,
            ease: 'power2.out',
            onUpdate: () => {
              const suffix = stat.textContent.includes('%') ? '%' : 
                           stat.textContent.includes('+') ? '+' : 
                           stat.textContent.includes('K') ? 'K+' : '';
              stat.textContent = Math.floor(obj.value) + suffix;
            }
          });
        }
      });
    });
  }

  // Floating elements animation
  gsap.to('.float-element', {
    y: -15,
    duration: 2,
    repeat: -1,
    yoyo: true,
    ease: 'sine.inOut'
  });

  // Header scroll effect
  const header = document.querySelector('header');
  if (header) {
    window.addEventListener('scroll', () => {
      if (window.scrollY > 100) {
        header.classList.add('glass-dark');
        header.classList.remove('glass');
      } else {
        header.classList.remove('glass-dark');
        header.classList.add('glass');
      }
    });
  }

  // Navbar link hover effect
  const navLinks = document.querySelectorAll('.nav-link');
  navLinks.forEach(link => {
    link.addEventListener('mouseenter', () => {
      gsap.to(link, {
        scale: 1.05,
        duration: 0.2,
        ease: 'power2.out'
      });
    });
    
    link.addEventListener('mouseleave', () => {
      gsap.to(link, {
        scale: 1,
        duration: 0.2,
        ease: 'power2.out'
      });
    });
  });

  // Button hover animations
  const primaryButtons = document.querySelectorAll('.btn-primary');
  primaryButtons.forEach(button => {
    button.addEventListener('mouseenter', () => {
      gsap.to(button, {
        scale: 1.05,
        duration: 0.2,
        ease: 'power2.out'
      });
    });
    
    button.addEventListener('mouseleave', () => {
      gsap.to(button, {
        scale: 1,
        duration: 0.2,
        ease: 'power2.out'
      });
    });
  });

  // Page load animation
  gsap.from('body', {
    duration: 0.5,
    opacity: 0,
    ease: 'power2.inOut'
  });

  // Typewriter effect
  const typewriterElements = document.querySelectorAll('.typewriter');
  typewriterElements.forEach(element => {
    const text = element.textContent;
    element.textContent = '';
    
    gsap.to(element, {
      duration: 2,
      text: text,
      ease: 'none',
      delay: 0.5
    });
  });
});