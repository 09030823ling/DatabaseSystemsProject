  <footer>
    © PARTY LAB · 團康遊戲與活動策劃
  </footer>

<script>
  const viewToggle = document.getElementById("viewToggle");
  if(viewToggle){viewToggle.addEventListener("click",()=>{const list=document.querySelector(".game-grid").classList.toggle("list-view");viewToggle.textContent=list?"卡片檢視":"列表檢視";viewToggle.setAttribute("aria-pressed",String(list));});}
  const search = document.getElementById('gameSearch');
  const favorites = document.getElementById('onlyFavorites');
  function filterCatalog(){let count=0;document.querySelectorAll('.game-card').forEach(card=>{card.hidden=!(card.textContent.toLowerCase().includes(search.value.trim().toLowerCase()) && (!favorites.checked || card.dataset.favorite==='1'));if(!card.hidden)count++;});document.getElementById('gameCount').textContent=`顯示 ${count} 款遊戲`;}
  if(search){search.addEventListener('input',filterCatalog);favorites.addEventListener('change',filterCatalog);filterCatalog();}
  document.querySelectorAll('.schedule-reorder-form').forEach(form => {
    const list = document.getElementById(form.dataset.listId);
    const inputs = form.querySelector('.schedule-order-inputs');
    const status = form.querySelector('.schedule-order-status');
    let draggedItem = null;
    const items = () => Array.from(list.querySelectorAll(':scope > [data-game-id]'));
    const refreshOrder = () => {
      const currentItems = items();
      currentItems.forEach((item, index) => {
        item.querySelector('.schedule-order').textContent = `#${index + 1}`;
      });
    };
    list.addEventListener('pointerdown', event => {
      const handle = event.target.closest('.schedule-drag-handle');
      if (!handle || (event.pointerType === 'mouse' && event.button !== 0)) return;
      draggedItem = handle.closest('[data-game-id]');
      handle.setPointerCapture(event.pointerId);
      draggedItem.classList.add('schedule-dragging');
      event.preventDefault();
    });
    list.addEventListener('pointermove', event => {
      if (!draggedItem) return;
      const target = items().find(item => {
        const bounds = item.getBoundingClientRect();
        return event.clientY >= bounds.top && event.clientY <= bounds.bottom;
      });
      if (!target || target === draggedItem) return;
      const bounds = target.getBoundingClientRect();
      list.insertBefore(draggedItem, event.clientY < bounds.top + bounds.height / 2 ? target : target.nextElementSibling);
      refreshOrder();
    });
    const finishDrag = () => {
      if (!draggedItem) return;
      if (draggedItem) draggedItem.classList.remove('schedule-dragging');
      draggedItem = null;
      refreshOrder();
      status.textContent = '順序已調整，請儲存。';
    };
    list.addEventListener('pointerup', finishDrag);
    list.addEventListener('pointercancel', finishDrag);
    form.addEventListener('submit', () => {
      inputs.replaceChildren();
      items().forEach(item => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'ordered_g_ids[]';
        input.value = item.dataset.gameId;
        inputs.appendChild(input);
      });
    });
    refreshOrder();
  });
  document.addEventListener('keydown', e=>{if(e.key==='Escape')closeModal();});
  function openModal(mode) {
    document.getElementById('authModal').classList.add('open');
    switchTab(mode);
  }
  function closeModal() {
    document.getElementById('authModal').classList.remove('open');
  }
  function switchTab(mode) {
    const isLogin = mode === 'login';
    const isRegister = mode === 'register';
    const isForgot = mode === 'forgot';
    const isReset = mode === 'reset';
    document.getElementById('formLogin').style.display = isLogin ? 'block' : 'none';
    document.getElementById('formReg').style.display = isRegister ? 'block' : 'none';
    document.getElementById('formResend').style.display = 'none';
    document.getElementById('formForgot').style.display = isForgot ? 'block' : 'none';
    if (document.getElementById('formReset')) {
      document.getElementById('formReset').style.display = isReset ? 'block' : 'none';
    }
    document.getElementById('tabLogin').classList.toggle('active', isLogin);
    document.getElementById('tabReg').classList.toggle('active', isRegister);
    document.querySelector('.tabs').style.display = (isForgot || isReset) ? 'none' : 'flex';
  }
  switchTab(<?= json_encode($activeAuthTab, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>);
</script>

</body>
</html>
