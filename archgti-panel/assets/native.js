(() => {
 'use strict';

 const root = document.querySelector('#wpbody-content');
 if (!root) return;

 const current = new URL(location.href);
 const screen = current.pathname.split('/').pop();
 const listScreens = ['edit.php', 'edit-comments.php', 'users.php', 'plugins.php', 'upload.php', 'edit-tags.php'];
 const isList = !current.searchParams.has('page') && listScreens.includes(screen);

 // Large integration tables scroll locally. Core list tables have their own responsive rows.
 for (const table of root.querySelectorAll('table')) {
  if (table.matches('.form-table,.wp-list-table') || table.closest('.ap-native-table-scroll,.media-modal')) continue;
  const wrapper = document.createElement('div');
  wrapper.className = 'ap-native-table-scroll';
  if ((table.rows[0]?.cells.length || 0) >= 4) table.classList.add('ap-native-wide-table');
  wrapper.tabIndex = 0;
  wrapper.setAttribute('role', 'region');
  wrapper.setAttribute('aria-label', table.caption?.textContent || 'Tabela — deslize para ver todas as colunas');
  table.before(wrapper);
  wrapper.append(table);
 }

 function normalize(value) {
  const url = new URL(value, current);
  url.searchParams.delete('archpanel_editor');
  url.searchParams.sort();
  return url.pathname + url.search;
 }

 function sameList(url) {
  if (url.pathname !== current.pathname || url.searchParams.has('page')) return false;
  return ['post_type', 'taxonomy'].every(key => {
   const fallback = key === 'post_type' ? 'post' : '';
   return (url.searchParams.get(key) || fallback) === (current.searchParams.get(key) || fallback);
  });
 }

 const navigation = [...document.querySelectorAll('.ap-nav-group a[href]')];
 const exact = navigation.filter(link => normalize(link.href) === normalize(current));
 const active = exact.length || !isList ? exact : navigation.filter(link => sameList(new URL(link.href)));
 for (const link of active) {
  link.classList.add('is-active');
  link.setAttribute('aria-current', 'page');
  const group = link.closest('details');
  if (group) group.open = true;
 }
})();
