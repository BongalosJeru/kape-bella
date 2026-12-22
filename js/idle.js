let idleTimer;
const idleLimit = 10 * 60 * 1000; // 10 minutes

function resetIdleTimer() {
  clearTimeout(idleTimer);
  idleTimer = setTimeout(() => {
    alert("Inactive for 10 minutes. You will be redirected to the login page.");
    window.location.href = "loginpage.php?timeout=1";
  }, idleLimit);
}

let lastX, lastY;
function detectMouseMove(e) {
  if (e.clientX !== lastX || e.clientY !== lastY) {
    lastX = e.clientX;
    lastY = e.clientY;
    resetIdleTimer();
  }
}

window.onload = resetIdleTimer;

window.addEventListener("mousemove", detectMouseMove);
window.addEventListener("keydown", resetIdleTimer);
window.addEventListener("click", resetIdleTimer);
window.addEventListener("wheel", resetIdleTimer, { passive: true });
window.addEventListener("scroll", resetIdleTimer, { passive: true });
window.addEventListener("touchstart", resetIdleTimer);
