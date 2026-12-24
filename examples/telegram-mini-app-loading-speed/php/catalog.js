const button = document.querySelector('#add');
const statusLine = document.querySelector('#status');
const timings = document.querySelector('#timings');

async function load(path) {
    const response = await fetch(path);
    if (!response.ok) throw new Error('HTTP ' + response.status);
    return response.json();
}

function showProduct(product) {
    document.querySelector('h1').textContent = product.name;
    button.textContent = 'Добавить за ' + product.price + ' ₽';
    button.onclick = () => { statusLine.textContent = 'В корзине 1 товар'; };
    button.disabled = false;
    performance.mark('catalog-usable');
    const duration = performance.measure('catalog-start', {
        start: 0, end: 'catalog-usable'
    }).duration;
    timings.textContent = 'До готовности кнопки: ' + Math.round(duration) + ' мс';
    window.Telegram?.WebApp?.ready();
}

const choosePoint = document.querySelector('#choose');
const mapPanel = document.querySelector('#map');
let attempt = 0;

async function openMap() {
    choosePoint.disabled = true;
    mapPanel.textContent = 'Загружаем схему…';
    try {
        const module = attempt === 0
            ? await import('./map.js')
            : await import('./map.js?retry=' + attempt);
        module.showMap(mapPanel);
    } catch {
        attempt += 1;
        mapPanel.textContent = 'Схема недоступна. Попробуйте ещё раз.';
    } finally {
        choosePoint.disabled = false;
    }
}

choosePoint.onclick = openMap;

async function start() {
    if (new URLSearchParams(location.search).get('map') === 'early') {
        await import('./map.js');
    }
    const product = await load('product.php');
    const slow = new URLSearchParams(location.search).has('before');
    const reviews = slow ? await load('reviews.php') : null;
    showProduct(product);
    document.querySelector('#reviews').disabled = false;
    if (!slow) {
        document.querySelector('#reviews').onclick = showReviews;
    } else {
        document.querySelector('#reviews').onclick = () => {
            document.querySelector('#rating').textContent = 'Оценка ' + reviews.rating;
        };
    }
}

async function showReviews() {
    const rating = document.querySelector('#rating');
    rating.textContent = 'Загружаем…';
    try {
        const data = await load('reviews.php');
        rating.textContent = 'Оценка ' + data.rating;
    } catch {
        rating.textContent = 'Повторите запрос отзывов';
    }
}

start().catch(() => {
    statusLine.textContent = 'Не удалось открыть товар. Обновите страницу.';
    window.Telegram?.WebApp?.ready();
});
