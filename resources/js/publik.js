/* Entri Portal Publik sinematik (Fase 10, D-117). Vanilla JS, tanpa React/Framer Motion. */
import { pasangPublik } from './publik/index.js';

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pasangPublik, { once: true });
} else {
    pasangPublik();
}
