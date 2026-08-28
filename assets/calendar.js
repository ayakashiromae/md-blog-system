document.querySelectorAll('.calendar').forEach((box)=>{
  const days=JSON.parse(box.dataset.days||'{}'), target=box.querySelector('[data-calendar]');
  const dates=Object.keys(days).sort(), latest=dates.at(-1), now=latest?new Date(latest+'T00:00:00'):new Date();
  let year=now.getFullYear(),month=now.getMonth();
  function draw(){const first=new Date(year,month,1),last=new Date(year,month+1,0);let html=`<div class="calendar-title">${year}年 ${month+1}月</div><div class="calendar-grid">`;
    for(const w of ['日','月','火','水','木','金','土'])html+=`<span>${w}</span>`;for(let i=0;i<first.getDay();i++)html+='<span></span>';
    for(let d=1;d<=last.getDate();d++){const key=`${year}-${String(month+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;html+=days[key]?`<a href="${days[key]}">${d}</a>`:`<span>${d}</span>`}target.innerHTML=html+'</div>'}
  box.querySelector('[data-prev]').onclick=()=>{month--;if(month<0){month=11;year--}draw()};box.querySelector('[data-next]').onclick=()=>{month++;if(month>11){month=0;year++}draw()};draw();
});
