import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { applyTheme } from '@/lib/theme';

const container = document.getElementById('versolect-root');

if (container) {
  applyTheme();
  createRoot(container).render(
    <StrictMode>
      <App />
    </StrictMode>
  );
}
