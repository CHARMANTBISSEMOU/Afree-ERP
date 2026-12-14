(() => {
    'use strict';
    const between = (min,max,rng=Math.random) => min + rng() * (max-min);
    const randomBirdCount = (rng=Math.random) => 1 + Math.floor(rng()*10);
    function randomLanding(width,height,rail,rng=Math.random) {
        const usable = Math.max(100,width-rail);
        const spot = [
            [0.04,.78], [.22,.92], [.65,.91], [.93,.74],
        ][Math.floor(rng()*4)];
        return {
            x:Math.max(rail,Math.min(width-25,rail + (spot[0]+between(-.035,.035,rng))*usable)),
            y:Math.max(50,Math.min(height-30,(spot[1]+between(-.055,.035,rng))*height)),
            direction:spot[0] < .5 ? 1 : -1,
        };
    }
    function randomTimes(rng=Math.random) {
        return { duration:Math.round(between(12500,16400,rng)), rest:Math.round(between(4300,9600,rng)) };
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = {randomBirdCount,randomLanding,randomTimes};
    }
    if (typeof document === 'undefined') return;

    const scene = document.querySelector('[data-bird-scene]');
    const template = scene?.querySelector('template');
    if (!template) return;
    const stage = scene.querySelector('.afree-bird-stage');
    const toggle = document.querySelector('[data-bird-toggle]');
    const once = scene.hasAttribute('data-bird-once');
    const reduce = matchMedia('(prefers-reduced-motion: reduce)');

    const colors = [
        ['#327d8f','#bd7545','#244758'],
        ['#9c7935','#edc069','#543e2e'],
        ['#708951','#c5b37b','#325446'],
        ['#9e5144','#d39168','#523637'],
        ['#526d99','#9c849e','#304058'],
    ];
    let paused=false, played=false, timer=0;
    try { paused = localStorage.getItem('afree-birds-paused') === '1'; } catch {}

    function clear() {
        window.clearTimeout(timer);
        timer=0;
        stage.replaceChildren();
    }
    function schedule(ms) {
        if (!(once && played) && !paused && !reduce.matches && !document.hidden) timer=window.setTimeout(flock,ms);
    }
    function flock() {
        if ((once && played) || paused || reduce.matches || document.hidden) return;
        played=true;
        const width=document.documentElement.clientWidth;
        const height=window.innerHeight;
        const rail=width>760 ? (document.querySelector('.shell>.rail')?.getBoundingClientRect().width ?? 0) : 0;
        const spot=randomLanding(width,height,rail);
        const count=randomBirdCount();
        const timings=randomTimes();
        const size=Math.round(Math.max(34,Math.min(68,width*.048)));
        const columns=Math.min(count,width < 620 ? 3 : 5);
        const margin=size*.65+(columns-1)*size*.31+7;
        const landingX=Math.max(rail+margin,Math.min(width-margin,spot.x));
        const birds=document.createDocumentFragment();
        let delay=0, last=0;
        for (let i=0;i<count;i++) {
            const bird=template.content.firstElementChild.cloneNode(true);
            const color=colors[Math.floor(Math.random()*colors.length)];
            const duration=once ? Math.round(between(2850,3350)) : timings.duration+Math.round(between(-800,1700));

            const dx=(i%columns-(columns-1)/2)*(size*.62)+between(-6,6);
            const dy=(Math.floor(i/columns)-(count>columns ?.5 : 0))*(size*.42)+between(-11,10);
            const x=landingX+dx;
            const y=Math.max(40,Math.min(height-24,spot.y+dy));
            const face=spot.direction;
            const available=face>0 ? width-size-x : x-rail-size;
            const roam=face*Math.max(12,Math.min(available,between(38,116)));
            const props={
                left:x+'px', top:y+'px', '--size':Math.round(size*between(.89,1.22))+'px',
                '--face':face,'--delay':delay+'ms','--flight':duration+'ms',
                '--roam':roam+'px','--flap':Math.round(between(235,345))+'ms',
                '--lift':Math.round(between(-32,-15))+'px',
                '--in':(-face*Math.min(700,Math.max(155,width*.46)))+'px',
                '--out':(face*Math.min(850,Math.max(185,width*.52)))+'px',
                '--body-color':color[0],'--breast-color':color[1],'--feather-color':color[2],
            };
            Object.entries(props).forEach(([key,value])=>bird.style.setProperty(key,value));
            birds.append(bird);
            last=Math.max(last,duration+delay);
            delay+=once ? 90 : Math.round(between(270,620));
        }
        stage.replaceChildren(birds);
        timer=window.setTimeout(()=>{stage.replaceChildren(); schedule(timings.rest);},last);
    }
    function reset() {
        clear();
        if (toggle) {
            toggle.hidden=reduce.matches;
            toggle.textContent=paused ? 'Reprendre les animations du décor' : 'Mettre en pause les animations du décor';
        }
        schedule(once ? 200 : Math.round(between(500,1600)));
    }
    toggle?.addEventListener('click',()=>{
        paused=!paused;
        try { localStorage.setItem('afree-birds-paused', paused?'1':'0'); } catch {}
        reset();
    });
    document.addEventListener('visibilitychange',reset);
    reduce.addEventListener('change',reset);

    window.addEventListener('pagehide',clear);
    window.addEventListener('pageshow',event=>{if(event.persisted) reset();});
    reset();
})();
