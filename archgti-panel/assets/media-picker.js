/* Shared selector over the registered WordPress Media Library. */
(() => {
 'use strict';

 function select({title = 'Biblioteca de mídia', button = 'Usar mídia', library = {}, multiple = false, onSelect}) {
  if (!window.wp?.media || typeof onSelect !== 'function') return false;
  const frame = window.wp.media({
   title,
   button: {text: button},
   library,
   multiple
  });
  const trigger = document.activeElement;
  frame.on('open', () => frame.content.mode('browse'));
  frame.once('select', () => onSelect(frame.state().get('selection').toJSON()));
  frame.once('close', () => {
   requestAnimationFrame(() => {
    frame.remove();
    if (trigger?.isConnected) trigger.focus({preventScroll: true});
   });
  });
  frame.open();
  return true;
 }

 window.ArchPanelMedia = {select};
})();
