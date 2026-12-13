document.addEventListener('DOMContentLoaded', () => {
    const board = document.querySelector('.jobs-applications .pipeline');
    if (!board) return;

    let card;
    let lane;
    function over(target) {
        if (lane === target) return;
        lane?.classList.remove('drop-target');
        lane = target;
        lane?.classList.add('drop-target');
    }

    board.addEventListener('dragstart', (event) => {
        if (!event.target.matches('.pipeline-card')) {
            event.preventDefault();
            return;
        }
        card = event.target;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('application/x-jobs-card', 'move');
        card.classList.add('moving');
    });
    board.addEventListener('dragover', (event) => {
        if (!card) return;
        const target = event.target.closest('.pipeline-lane');
        over(target && !target.contains(card) ? target : null);
        if (lane) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
        }
    });
    board.addEventListener('dragleave', (event) => {
        if (!board.contains(event.relatedTarget)) over(null);
    });
    board.addEventListener('dragend', () => {
        card?.classList.remove('moving');
        card = null;
        over(null);
    });
    board.addEventListener('drop', (event) => {
        if (!card || !lane || !lane.contains(event.target)) return;
        event.preventDefault();
        const form = card.querySelector('form');
        form.elements.stage.value = lane.dataset.stage;
        form.requestSubmit();
    });
    board.addEventListener('submit', (event) => {
        const form = event.target;
        const from = form.closest('.pipeline-lane').dataset.stage;
        if (from === 'interview' || ['offer', 'declined'].includes(form.elements.stage.value)) {
            if (!window.confirm(board.dataset.confirm)) {
                event.preventDefault();
                form.reset();
            }
        }
    });
});
