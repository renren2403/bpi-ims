import Chart from 'chart.js/auto';

window.Chart = Chart;
window.dispatchEvent(new CustomEvent('bpi:charts-ready'));
