/* Registers the service worker and powers any [data-pwa-install] button. */
(() => {
  const script = document.currentScript;
  const swUrl = script?.dataset.sw;

  if ("serviceWorker" in navigator && swUrl && window.isSecureContext) {
    window.addEventListener("load", () => {
      navigator.serviceWorker.register(swUrl).catch(error => {
        console.warn("Service worker registration failed:", error);
      });
    });
  }

  let deferredPrompt = null;
  const buttons = () => document.querySelectorAll("[data-pwa-install]");
  const isStandalone = () =>
    window.matchMedia("(display-mode: standalone)").matches || window.navigator.standalone === true;

  // Chrome, Edge and Android fire this when the app can be installed.
  window.addEventListener("beforeinstallprompt", event => {
    event.preventDefault();
    deferredPrompt = event;
    buttons().forEach(button => { button.hidden = false; });
  });

  window.addEventListener("appinstalled", () => {
    deferredPrompt = null;
    buttons().forEach(button => { button.hidden = true; });
  });

  document.addEventListener("click", async event => {
    const button = event.target.closest("[data-pwa-install]");
    if (!button) return;
    event.preventDefault();

    if (deferredPrompt) {
      deferredPrompt.prompt();
      await deferredPrompt.userChoice;
      deferredPrompt = null;
      button.hidden = true;
      return;
    }

    // iPhone/iPad Safari has no install prompt; explain the manual steps.
    alert('To install Road Report, tap the Share button in Safari, then "Add to Home Screen".');
  });

  // Offer the iOS instructions only on iOS Safari, where no prompt event exists.
  const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent)
    || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
  document.addEventListener("DOMContentLoaded", () => {
    if (isIos && !isStandalone()) buttons().forEach(button => { button.hidden = false; });
  });
})();
