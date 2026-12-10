const { chromium } = require('playwright');
(async () => {
  const S = require('path').resolve(process.argv[2] || __dirname), FPS = 30;
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1080, height: 1920 } });
  await p.goto('file://' + S + '/tiktok.html'); await p.waitForTimeout(800);
  const n = Math.round(await p.evaluate(() => DURATION) * FPS);
  for (let i = 0; i < n; i++) {
    await p.evaluate(t => render(t), i / FPS);
    await p.screenshot({ path: `${S}/frames/f${String(i).padStart(5, '0')}.jpg`, type: 'jpeg', quality: 92 });
  }
  console.log('frames', n);
  await b.close();
})();
