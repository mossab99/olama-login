(() => {
    const counter = document.getElementById('ol-hold');
    if (!counter) return;
    const end = Date.now() + Number(counter.dataset.seconds) * 1000;
    const tick = () => {
        const left = Math.ceil((end - Date.now()) / 1000);
        if (left <= 0) {
            counter.parentElement.textContent = counter.dataset.ready;
            return;
        }
        counter.textContent = [Math.floor(left / 60), left % 60]
            .map(n => String(n).padStart(2, '0')).join(':');
        setTimeout(tick, 1000);
    };
    tick();
})();
