(() => {
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  const move = (element, frames, duration = 200) => {
    if (!reduced.matches && element && typeof element.animate === 'function') {
      element.animate(frames, {duration, easing: 'ease-out'});
    }
  };
  document.querySelectorAll('[data-afree-intro]').forEach((element) => {
    move(element, [{ opacity: .75, transform: 'translateY(6px)' }, { opacity: 1, transform: 'translateY(0)' }], 220);
  });
  document.addEventListener('focusin', (event) => {
    const form = event.target.closest('[data-afree-focus]');
    if (!form) return;
    form.dataset.focused = 'true';
  });
  document.addEventListener('focusout', (event) => {
    const form = event.target.closest('[data-afree-focus]');
    if (form && !form.contains(event.relatedTarget)) delete form.dataset.focused;
  });
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-afree-action]');
    if (button) move(button, [{ transform: 'scale(.97)' }, { transform: 'scale(1)' }], 155);
  });
  document.querySelectorAll('[data-afree-price-example]').forEach((example) => {
    const qty = example.querySelector('input');
    const result = example.querySelector('output');
    const reason = example.querySelector('[data-afree-price-reason]');
    const update = () => {
      if (qty.value === '') return;
      const n = Number(qty.value);
      if (!Number.isInteger(n) || n < 1 || n > 99) return;
      const special = n >= 10;
      const formatter = new Intl.NumberFormat('fr-FR');
      result.textContent = formatter.format(special ? 900 : 1000) + ' FCFA par cahier';
      reason.textContent = special ? 'Tarif volume : le seuil de 10 cahiers est atteint.' : 'Prix normal : il faut au moins 10 cahiers pour profiter du tarif volume.';
      example.classList.toggle('fx-price-achieved', special);
      move(result, [{ opacity: .58, transform: 'translateY(3px)' }, { opacity: 1, transform: 'translateY(0)' }], 170);
    };
    qty.addEventListener('input', update);
    example.querySelectorAll('button[data-qty]').forEach((button) => button.addEventListener('click', () => {
      qty.value = button.dataset.qty;
      update();
    }));
  });
})();
