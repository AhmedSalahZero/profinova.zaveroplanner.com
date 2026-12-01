// Chart.js, loaded the first time a page draws a chart.
export async function loadChart() {
  return (await import('chart.js/auto')).default
}
