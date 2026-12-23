/* Masar portal behaviour: theme, print, project switch and KPI charts. */
(function () {
	'use strict';

	var THEME_KEY = 'masar-theme';

	function readTheme() {
		try {
			return window.localStorage.getItem(THEME_KEY);
		} catch (error) {
			return null;
		}
	}

	function saveTheme(value) {
		try {
			window.localStorage.setItem(THEME_KEY, value);
		} catch (error) {
			/* Private mode: the toggle still works for this page. */
		}
	}

	function applyTheme(value) {
		if ('dark' === value) {
			document.documentElement.setAttribute('data-theme', 'dark');
		} else if ('light' === value) {
			document.documentElement.setAttribute('data-theme', 'light');
		} else {
			document.documentElement.removeAttribute('data-theme');
		}
		var button = document.querySelector('[data-masar-theme-toggle]');
		if (button) {
			button.setAttribute('aria-pressed', 'dark' === value ? 'true' : 'false');
		}
	}

	var fixedTheme = document.documentElement.getAttribute('data-masar-fixed-theme');
	if (!fixedTheme) {
		applyTheme(readTheme());
	}

	document.addEventListener('click', function (event) {
		var themeButton = event.target.closest('[data-masar-theme-toggle]');
		if (themeButton) {
			var next = 'dark' === readTheme() ? 'light' : 'dark';
			saveTheme(next);
			applyTheme(next);
			document.dispatchEvent(new CustomEvent('masar:theme-changed'));
			return;
		}
		var printButton = event.target.closest('[data-masar-print]');
		if (printButton) {
			window.print();
		}
	});

	document.addEventListener('change', function (event) {
		var select = event.target.closest('[data-masar-project-switch]');
		if (select && select.form) {
			select.form.submit();
		}
	});

	function formatValue(value, unit, decimals) {
		if (value === null || typeof value === 'undefined') {
			return '';
		}
		var digits = typeof decimals === 'number' ? decimals : 0;
		var text = Number(value).toLocaleString(undefined, {
			minimumFractionDigits: digits,
			maximumFractionDigits: digits
		});
		if (unit === 'percent') {
			text += '%';
		}
		return text;
	}

	function cssColor(name, fallback) {
		var probe = document.body || document.documentElement;
		var value = window.getComputedStyle(probe).getPropertyValue(name);
		value = value ? value.trim() : '';
		return value || fallback;
	}

	function chartPalette() {
		return {
			text: cssColor('--masar-text', '#0f172a'),
			muted: cssColor('--masar-muted', '#64748b'),
			border: cssColor('--masar-border', '#e2e8f0'),
			surface: cssColor('--masar-surface', '#ffffff'),
			background: cssColor('--masar-bg', '#ffffff')
		};
	}

	var charts = [];

	function buildChart(canvas, payload) {
		if (!window.Chart || !payload || !payload.data) {
			return;
		}
		if (window.ChartAnnotation) {
			window.Chart.register(window.ChartAnnotation);
		}

		var isRtl = 'rtl' === document.documentElement.getAttribute('dir');
		var unit = payload.data.unit;
		var decimals = payload.data.decimals;
		var palette = chartPalette();
		var annotations = payload.data.annotations || {};

		Object.keys(annotations).forEach(function (key) {
			var annotation = annotations[key];
			if (annotation && annotation.label) {
				annotation.label.backgroundColor = palette.text;
				annotation.label.color = palette.surface;
			}
		});

		var config = {
			type: 'line',
			data: {
				labels: payload.data.labels,
				datasets: payload.data.datasets
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				interaction: { mode: 'index', intersect: false },
				plugins: {
					legend: {
						position: 'bottom',
						rtl: isRtl,
						labels: { boxWidth: 12, color: palette.muted, font: { size: 10 } }
					},
					tooltip: {
						rtl: isRtl,
						backgroundColor: palette.text,
						titleColor: palette.surface,
						bodyColor: palette.surface,
						borderColor: palette.border,
						borderWidth: 1,
						callbacks: {
							label: function (context) {
								var label = context.dataset.label || '';
								var value = context.parsed.y;
								if (value === null || typeof value === 'undefined') {
									return label;
								}
								return label + ': ' + formatValue(value, unit, decimals);
							}
						}
					},
					annotation: {
						annotations: annotations
					}
				},
				scales: {
					x: {
						reverse: isRtl,
						ticks: { maxRotation: 0, autoSkip: true, color: palette.muted, font: { size: 10 } },
						grid: { display: false }
					},
					y: {
						beginAtZero: false,
						ticks: {
							color: palette.muted,
							font: { size: 10 },
							callback: function (value) {
								return formatValue(value, unit, decimals);
							}
						},
						grid: { color: palette.border }
					}
				}
			}
		};

		try {
			charts.push({ canvas: canvas, payload: payload, instance: new window.Chart(canvas.getContext('2d'), config) });
		} catch (error) {
			canvas.parentNode.textContent = '';
		}
	}

	function initCharts() {
		var node = document.getElementById('masar-chart-data');
		if (!node) {
			return;
		}
		var payloads;
		try {
			payloads = JSON.parse(node.textContent || '[]');
		} catch (error) {
			return;
		}
		payloads.forEach(function (payload) {
			var canvas = document.getElementById('masar-chart-' + payload.id);
			if (canvas) {
				buildChart(canvas, payload);
			}
		});
	}

	function redrawCharts() {
		charts.forEach(function (entry) {
			if (entry.instance) {
				entry.instance.destroy();
			}
		});
		charts = [];
		initCharts();
	}

	document.addEventListener('masar:theme-changed', redrawCharts);

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', initCharts);
	} else {
		initCharts();
	}
})();

(function(){
 const nav=document.querySelector('.mr-anchor');
 if(!nav)return;
 document.querySelectorAll('.mr-marker').forEach(marker=>{
  const section=marker.nextElementSibling;
  if(!section || section.classList.contains('mr-marker'))return;
  const link=document.createElement('a');link.href='#'+marker.id;link.textContent=marker.dataset.title;
  nav.append(link);
 });
 nav.hidden=!nav.childElementCount;
 if(!matchMedia('(prefers-reduced-motion: reduce)').matches && 'IntersectionObserver' in window){
  const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
   if(entry.isIntersecting){entry.target.classList.add('mr-active');observer.unobserve(entry.target);}
  }));
  document.querySelectorAll('.masar-kpi-latest,.mr-ring,.masar-timeline li').forEach(node=>observer.observe(node));
 }
})();
