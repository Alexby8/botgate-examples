export function showMap(panel) {
    const canvas = document.createElement('canvas');
    canvas.width = 480;
    canvas.height = 190;
    canvas.style.width = '100%';
    canvas.setAttribute('aria-label', 'Схема двух учебных пунктов выдачи');
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#e7f2eb';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 20;
    ctx.beginPath();
    ctx.moveTo(0, 135);
    ctx.lineTo(480, 50);
    ctx.moveTo(235, 0);
    ctx.lineTo(275, 190);
    ctx.stroke();
    panel.replaceChildren(canvas);
    const selection = document.createElement('p');
    for (const point of [
        { name: 'Парк', x: 90, y: 120 },
        { name: 'Вокзал', x: 365, y: 70 }
    ]) {
        ctx.fillStyle = '#174d43';
        ctx.beginPath();
        ctx.arc(point.x, point.y, 9, 0, 2 * Math.PI);
        ctx.fill();
        ctx.font = 'bold 22px system-ui';
        ctx.fillText(point.name, point.x - 32, point.y - 20);
        const button = document.createElement('button');
        button.textContent = point.name;
        button.onclick = () => { selection.textContent = 'Самовывоз: ' + point.name; };
        panel.append(button);
    }
    panel.append(selection);
}
