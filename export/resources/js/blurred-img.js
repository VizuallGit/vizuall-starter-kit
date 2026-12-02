// Lazy loading med sløret pladsholder, som i
// https://blog.webdevsimplified.com/2023-05/lazy-load-images/
//
// To former findes i kittet, og begge håndteres her:
// 1. Uden indpakning (builder/components/image): <img class="blurred-img"> er
//    selv pladsholderen. src er en lille udgave, som CSS slører; når det fulde
//    billede er hentet, får billedet .loaded og skærpes frem.
// 2. Med indpakning (components/image, components/picture):
//    <div class="blurred-img"> med en lille udgave som baggrund og <img>
//    indeni; indpakningen får .loaded, og billedet toner frem.
//
// Det fulde billede hentes først, når det er 100 px fra skærmen: skabelonen
// skriver det i data-src/data-srcset (og på <source data-srcset> i en
// <picture>); her flyttes det over, når IntersectionObserver ser billedet.

// Elementet der får .loaded (img selv eller indpakningen) og billedet i det.
function parts(el) {
  return el instanceof HTMLImageElement ? [el, el] : [el, el.querySelector("img")]
}

// complete er også sand for den lille udgave, så efter show() er det det
// fulde billedes load der tæller.
function sharpen(el) {
  const [target, img] = parts(el)
  if (!img) return
  function loaded() {
    target.classList.add("loaded")
  }
  if (img.complete) {
    loaded()
  } else {
    img.addEventListener("load", loaded, { once: true })
  }
}

// Venter billedet stadig på at komme på skærmen? Efter et Live Preview-morph
// står src igen på pladsholderen, og så venter det igen.
function waiting(img) {
  return !!img && img.dataset.src !== undefined && img.getAttribute("src") !== img.dataset.src
}

function show(el) {
  const [, img] = parts(el)
  if (!img) return
  const scope = img.parentElement instanceof HTMLPictureElement ? img.parentElement : el
  scope.querySelectorAll("source[data-srcset], img[data-srcset]").forEach(s => {
    s.setAttribute("srcset", s.dataset.srcset)
  })
  if (img.dataset.srcset !== undefined) img.setAttribute("srcset", img.dataset.srcset)
  // Det er tid nu — loading="lazy" ville ellers vente på Chromes egen afstand.
  img.loading = "eager"
  img.setAttribute("src", img.dataset.src)
  sharpen(el)
}

const observer = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (!entry.isIntersecting) return
    observer.unobserve(entry.target)
    show(entry.target)
  })
}, { rootMargin: "100px 0px" })

function init() {
  document.querySelectorAll(".blurred-img").forEach(el => {
    const [, img] = parts(el)
    if (!waiting(img)) {
      sharpen(el)
    } else if (navigator.webdriver) {
      // Screenshots (Visual Editors Patterns-billeder) skal have alle billeder.
      show(el)
    } else {
      observer.observe(el)
    }
  })
}

init()

// Live Preview morpher HTML'en og fjerner dermed loaded-klassen og det src,
// scriptet har sat. Efter hvert morph køres det samme igen.
window.addEventListener("statamic:preview-updated", init)
