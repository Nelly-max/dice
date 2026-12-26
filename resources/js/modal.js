// modal.js
document.addEventListener("DOMContentLoaded", () => {

  window.showModal = async function(modalId) {
    window.closeModal();

    const modal = document.getElementById(modalId);
    if (!modal) return; // element not in DOM yet — skip silently

    modal.classList.remove("closing");
    modal.style.display = "block";
    modal.classList.add("active");

    if (modal.classList.contains("sheet")) {
      document.body.style.overflow = "hidden";
      enableSheetSwipe(modal);
    }

    const overlay = modal.querySelector(".modal-overlay");
    if (overlay) overlay.onclick = () => window.closeModal();

    function onKey(e) {
      if (e.key === "Escape") window.closeModal();
    }
    document.addEventListener("keydown", onKey);

    modal._cleanup = () => {
      document.removeEventListener("keydown", onKey);
      if (overlay) overlay.onclick = null;
    };


    if (modalId === "mapModal") {

        requestAnimationFrame(() => {
          setTimeout(() => {

              initDeliveryMap();

              // IMPORTANT: force Google Maps resize
              if (map) {
                  google.maps.event.trigger(map, "resize");
              }

          }, 300);
      });
    }
  };

  window.closeModal = function() {
    document.querySelectorAll(".modal").forEach(modal => {
      const isSheet = modal.classList.contains("sheet");

      // a sheet that is open rolls back down before it disappears
      if (isSheet && modal.classList.contains("active") && !modal.classList.contains("closing")) {
        modal.classList.add("closing");
        modal.classList.remove("active");
        setTimeout(() => {
          if (modal.classList.contains("closing")) {
            modal.classList.remove("closing");
            modal.style.display = "none";
          }
        }, 240);
      } else if (!isSheet) {
        modal.style.display = "none";
        modal.classList.remove("active");
      }

      if (modal._cleanup) {
        modal._cleanup();
        delete modal._cleanup;
      }
    });

    document.body.style.overflow = "";
  };

  /*
   * Swipe a sheet down to close it: drag its grab bar or its header (.sheet-handle, .sheet-head,
   * the location sheet's .loc-head) down past 90px, or flick it down. Short drags spring back.
   * Taps on buttons in the header still work (nothing moves until the finger moves).
   */
  function enableSheetSwipe(modal) {
    const panel = modal.querySelector(".sheet-panel");
    if (!panel || panel._swipe) return;
    panel._swipe = true;

    const grips = ".sheet-handle, .sheet-head, .loc-head";
    let startY = null;
    let startT = 0;
    let dy = 0;

    panel.addEventListener("touchstart", e => {
      if (!e.target.closest(grips) || e.touches.length > 1) return;
      startY = e.touches[0].clientY;
      startT = Date.now();
      dy = 0;
      panel.style.transition = "none";
    }, { passive: true });

    panel.addEventListener("touchmove", e => {
      if (startY === null) return;
      dy = Math.max(0, e.touches[0].clientY - startY);
      panel.style.animation = "none";
      panel.style.transform = `translateY(${dy}px)`;
    }, { passive: true });

    const end = () => {
      if (startY === null) return;
      const fast = dy > 30 && dy / Math.max(1, Date.now() - startT) > 0.6; // a quick flick down
      startY = null;
      panel.style.transition = "transform .22s ease";
      if (dy > 90 || fast) {
        panel.style.transform = "translateY(100%)";
        setTimeout(() => {
          window.closeModal();
          panel.style.transition = "";
          panel.style.transform = "";
          panel.style.animation = "";
        }, 200);
      } else {
        panel.style.transform = "";
        setTimeout(() => { panel.style.transition = ""; panel.style.animation = ""; }, 230);
      }
    };
    panel.addEventListener("touchend", end);
    panel.addEventListener("touchcancel", end);
  }

});
