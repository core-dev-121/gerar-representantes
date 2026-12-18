// Gráficos (Chart.js) com as cores da marca.
import { CORES } from './mapa.js';

const instancias = new WeakMap();

export function grafico(canvas, config) {
  if (!window.Chart || !canvas) return null;
  instancias.get(canvas)?.destroy();
  Chart.defaults.font.family = getComputedStyle(document.documentElement).fontFamily;
  Chart.defaults.color = '#6b5d82';
  const c = new Chart(canvas, {
    ...config,
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: { duration: 400 },
      ...config.options,
      plugins: {
        legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
        tooltip: { backgroundColor: '#2d1b4e', padding: 10, cornerRadius: 8 },
        ...(config.options?.plugins || {}),
      },
    },
  });
  instancias.set(canvas, c);
  return c;
}

export const cor = (i) => CORES[i % CORES.length];
export const transparente = (hex, a = 0.15) => {
  const n = parseInt(hex.slice(1), 16);
  return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
};
export const eixos = (extra = {}) => ({
  x: { grid: { display: false }, ...(extra.x || {}) },
  y: { beginAtZero: true, grid: { color: '#f0ebf6' }, ticks: { precision: 0 }, ...(extra.y || {}) },
});
