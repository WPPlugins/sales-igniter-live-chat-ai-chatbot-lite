// Phones: the app's height follows the part of the screen that is really visible. iOS Safari, and Chrome on Android
// by default, keep the page's size when the on-screen keyboard opens and only shrink the visual viewport, so an app of
// the page's full height would keep its reply box under the keyboard. While the visible part is clearly shorter than
// the window (a keyboard, not a toolbar) and not zoomed in, --silc-vvh and --silc-vvtop on <html> give its height and
// its offset from the top; styles.css reads them at phone sizes only (the "phones" section) and falls back to 100dvh.

/** Below this many pixels of difference it is a browser toolbar sliding, not a keyboard. */
export const KEYBOARD_MIN = 80;

/** Starts following the visual viewport; returns a function that stops it and clears the properties. */
export function fitToScreen(win = window) {
  const vv = win.visualViewport;
  if (!vv) {
    return () => undefined;
  }
  const root = win.document.documentElement;
  let frame = 0;
  const clear = () => {
    root.style.removeProperty('--silc-vvh');
    root.style.removeProperty('--silc-vvtop');
  };
  const apply = () => {
    frame = 0;
    if (vv.scale <= 1.01 && win.innerHeight - vv.height > KEYBOARD_MIN) {
      root.style.setProperty('--silc-vvh', `${Math.round(vv.height)}px`);
      root.style.setProperty('--silc-vvtop', `${Math.max(0, Math.round(vv.offsetTop))}px`);
    } else {
      clear();
    }
  };
  // one update per frame: the keyboard's slide fires many events
  const schedule = () => {
    if (!frame) {
      frame = win.requestAnimationFrame(apply);
    }
  };
  vv.addEventListener('resize', schedule);
  vv.addEventListener('scroll', schedule);
  apply();
  return () => {
    vv.removeEventListener('resize', schedule);
    vv.removeEventListener('scroll', schedule);
    if (frame) {
      win.cancelAnimationFrame(frame);
      frame = 0;
    }
    clear();
  };
}
