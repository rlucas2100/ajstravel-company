for (const action of document.querySelectorAll('.dashboard-action')) {
  action.addEventListener('pointerenter', (event) => {
    if (event.pointerType === 'mouse') action.setAttribute('data-mouse-hover', '')
  })
  const clearHover = () => action.removeAttribute('data-mouse-hover')
  action.addEventListener('pointerleave', clearHover)
  action.addEventListener('pointercancel', clearHover)
}
