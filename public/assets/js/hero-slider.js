(function () {
  "use strict";

  var hero = document.getElementById("r6Hero");
  if (!hero) return;

  var slides = Array.from(hero.querySelectorAll(".r6-hero-slide"));
  var dots = Array.from(hero.querySelectorAll(".r6-hero-dot"));
  var prevButton = hero.querySelector(".r6-hero-prev");
  var nextButton = hero.querySelector(".r6-hero-next");

  if (slides.length <= 1) {
    // اگر فقط یک بنر هست، همان را نشان بده و بقیه را مخفی کن
    slides.forEach(function (slide, i) {
      slide.classList.toggle("is-active", i === 0);
    });
    return;
  }

  var current = 0;
  var timer = null;

  function showSlide(index) {
    current = (index + slides.length) % slides.length;

    slides.forEach(function (slide, i) {
      var active = i === current;
      slide.classList.toggle("is-active", active);
    });

    dots.forEach(function (dot, i) {
      dot.classList.toggle("is-active", i === current);
    });
  }

  function nextSlide() {
    showSlide(current + 1);
  }
  function prevSlide() {
    showSlide(current - 1);
  }

  function restartAutoPlay() {
    clearInterval(timer);
    timer = setInterval(nextSlide, 5000);
  }

  if (nextButton)
    nextButton.addEventListener("click", function (e) {
      e.preventDefault();
      nextSlide();
      restartAutoPlay();
    });

  if (prevButton)
    prevButton.addEventListener("click", function (e) {
      e.preventDefault();
      prevSlide();
      restartAutoPlay();
    });

  dots.forEach(function (dot, index) {
    dot.addEventListener("click", function (e) {
      e.preventDefault();
      showSlide(index);
      restartAutoPlay();
    });
  });

  hero.addEventListener("mouseenter", function () {
    clearInterval(timer);
  });
  hero.addEventListener("mouseleave", restartAutoPlay);

  // اولین اسلاید را نشان بده، بقیه را مخفی کن
  showSlide(0);
  restartAutoPlay();
})();
