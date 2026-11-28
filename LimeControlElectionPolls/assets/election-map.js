// SPDX-License-Identifier: GPL-2.0-or-later
(() => {
  const svg = document.getElementById('ep-election-map');
  const controls = document.querySelector('.ep-map-controls');
  if (!svg || !controls) return;
  let x = 0, y = 0, width = 720, drag, suppressClick = false;
  const render = () => svg.setAttribute('viewBox', [x,y,width,width*5/9].join(' '));
  function zoom(factor) {
    const next = Math.max(22.5,Math.min(1440,width*factor));
    x += (width-next)/2;
    y += (width-next)*5/18;
    width = next;
    render();
  }
  controls.hidden = false;
  controls.addEventListener('click', event => {
    const cmd = event.target.dataset.mapCommand;
    if (cmd === 'in') zoom(0.5);
    if (cmd === 'out') zoom(2);
    if (cmd === 'reset') { x=0; y=0; width=720; render(); }
  });
  svg.addEventListener('keydown', event => {
    const direction = {ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
    if (!direction) return;
    event.preventDefault();
    x += direction[0]*width/8;
    y += direction[1]*width/8;
    render();
  });
  svg.addEventListener('pointerdown', event => {
    if (!event.isPrimary || event.button !== 0) return;
    suppressClick=false;
    drag={id:event.pointerId,px:event.clientX,py:event.clientY,x,y};
  });
  svg.addEventListener('pointermove', event => {
    if (!drag || event.pointerId !== drag.id) return;
    const dx=event.clientX-drag.px, dy=event.clientY-drag.py;
    if (!suppressClick && Math.hypot(dx,dy)<5) return;
    suppressClick=true;
    svg.setPointerCapture(event.pointerId);
    const scale=svg.getScreenCTM().a;
    x=drag.x-dx/scale;
    y=drag.y-dy/scale;
    render();
  });
  const release=() => { drag=null; };
  window.addEventListener('pointerup',release);
  window.addEventListener('pointercancel',release);
  svg.addEventListener('click',event => {
    if (suppressClick) { event.preventDefault(); suppressClick=false; }
  },true);
})();
