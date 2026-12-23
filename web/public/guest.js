// The QR code of the invited person's sign-in code (GuestPages): the only script of these pages.
(() => {
  const box = document.getElementById('qr');
  if (!box) return;
  const qr = qrcode(0, 'M'); qr.addData(box.dataset.uri); qr.make();
  box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
})();
