(() => {
 'use strict';
 const url=window.ArchPanelVideo?.library;
 const header=document.querySelector('#agvo-app .agvo-hero > div');
 if(!url||!header)return;
 const link=document.createElement('a');
 link.className='ap-workspace-back';
 link.href=url;
 link.textContent='← Biblioteca de mídia';
 header.prepend(link);
})();
