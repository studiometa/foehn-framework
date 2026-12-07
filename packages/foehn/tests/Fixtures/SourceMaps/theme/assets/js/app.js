function mountCard(card) {
    return card.querySelector('.title').textContent;
}

export function start() {
    mountCard(document.querySelector('.card'));
}

start();
