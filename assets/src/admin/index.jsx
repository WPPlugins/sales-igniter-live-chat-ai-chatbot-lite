import { createRoot } from '@wordpress/element';
import '@fontsource-variable/montserrat/wght.css';
import './styles.css';
import './labels';
import './kit';
import { App } from './App';
import { fitToScreen } from './screen-fit';

// Scripts that follow this one add their parts while the page loads, so the app starts once it has finished: on
// DOMContentLoaded, or on the next tick when that has already passed.
function mount() {
  const el = document.getElementById('silc-app');
  if (el) {
    fitToScreen();
    createRoot(el).render(<App />);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mount);
} else {
  window.setTimeout(mount, 0);
}
