const menuButton=document.querySelector('.menu-button'),mobileNav=document.querySelector('.mobile-nav');
function closeMenu(){mobileNav.classList.remove('open');menuButton.setAttribute('aria-expanded','false')}
menuButton.addEventListener('click',()=>{const open=mobileNav.classList.toggle('open');menuButton.setAttribute('aria-expanded',String(open))});
mobileNav.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeMenu));
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&mobileNav.classList.contains('open')){closeMenu();menuButton.focus()}});
document.addEventListener('click',e=>{if(!e.target.closest('.site-header'))closeMenu()});
const themeButton=document.querySelector('.theme-button');function themeLabel(){const dark=document.documentElement.classList.contains('dark');themeButton.setAttribute('aria-pressed',String(dark));themeButton.setAttribute('aria-label',dark?'Switch to light mode':'Switch to dark mode')}
themeButton.addEventListener('click',()=>{document.documentElement.classList.toggle('dark');try{localStorage.setItem('amethyst-theme',document.documentElement.classList.contains('dark')?'dark':'light')}catch(e){}themeLabel()});themeLabel();
const gallery=document.querySelector('#gallery-track');document.querySelectorAll('[data-scroll]').forEach(b=>b.addEventListener('click',()=>gallery.scrollBy({left:Number(b.dataset.scroll)*265,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})));
document.querySelectorAll('[data-open-price]').forEach(a=>a.addEventListener('click',()=>{document.querySelectorAll('.price-category').forEach(d=>{d.open=d.querySelector('summary').textContent.includes(a.dataset.openPrice)})}));
// Each category stays open until the visitor chooses to close it.
document.querySelector('#copyright-year').textContent=new Date().getFullYear();

/* Sticky news banner. One place to edit: set STICKY_NEWS to null to remove it everywhere. */
const STICKY_NEWS={text:'We’re recruiting: nail technician & beauty therapist.',link:'See the vacancy',href:'join-the-team.html'};
(()=>{
const header=document.querySelector('.site-header');
if(!STICKY_NEWS||!header||/join-the-team/.test(location.pathname))return;
const bar=document.createElement('div');
bar.className='sticky-news';
const p=document.createElement('p');
p.append(STICKY_NEWS.text+' ');
const a=document.createElement('a');
a.href=STICKY_NEWS.href;a.textContent=STICKY_NEWS.link;
p.append(a);bar.append(p);
header.prepend(bar);
})();
