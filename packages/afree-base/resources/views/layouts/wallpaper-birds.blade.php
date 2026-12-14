<div class="afree-bird-scene" data-bird-scene @if(request()->routeIs('afree.first-start')) data-bird-once @endif aria-hidden="true">
<div class="afree-bird-stage"></div>
<template>
    <span class="afree-bird">
        <svg viewBox="0 0 92 65" width="92" height="65" focusable="false" aria-hidden="true">
            <g class="afree-bird-air">
                <path class="afree-bird-tail" d="M33 39 7 33l7 8-11 1 17 7 15-1Z"/>
                <g class="afree-bird-wing far">
                    <path class="afree-bird-tail" d="M52 38C36 36 24 26 15 12l4 2-5-9 8 8-2-8 9 12-1-6 11 12 9 4Z"/>
                    <path class="afree-bird-quills" d="m19 14 18 14m-15-15 18 16m-11-11 14 12"/>
                </g>
                <path class="afree-bird-body" d="M23 41c10-7 23-12 43-12 3-1 5-9 11-10 5-1 9 3 9 7l6 1-7 3c-6 12-21 18-38 22-9 2-17-1-26-4Z"/>
                <path class="afree-bird-belly" d="M28 44c14 2 32-4 43-12 4-4 7-4 11-3-5 12-21 18-37 21-7 1-13-2-17-6Z"/>
                <g class="afree-bird-wing near">
                    <path class="afree-bird-folded" d="M59 38C49 28 36 17 20 7l7 9-11-6 9 10-11-5 10 10-9-3 10 9-8-2 11 8 13 6c8 4 13 2 18-5Z"/>
                    <path class="afree-bird-feather-shade" d="M59 38c-8-6-12-10-21-12l-14-1 7 12 14 6c5 2 10 0 14-5Z"/>
                    <path class="afree-bird-quills" d="m27 16 24 22m-26-18 23 18m-24-13 22 15m-21-9 18 10"/>
                </g>
                <path class="afree-bird-eye-line" d="M77 23c2-1 4 0 6 1"/>
                <circle class="afree-bird-eye" cx="81" cy="24.7" r="1.8"/><circle cx="81.6" cy="24" r=".62" fill="#fff"/>
            </g>
            <g class="afree-bird-ground">
                <ellipse class="afree-bird-shadow" cx="46" cy="58" rx="26" ry="3"/>
                <path class="afree-bird-feet" d="m43 47-2 9-6 2m7-2 5 2m5-10 1 8 5 2m-5-2-4 1"/>
                <path class="afree-bird-tail" d="M35 38 8 34l7 8-9 1 17 5 14-1Z"/>
                <path class="afree-bird-body" d="M23 43c6-8 19-13 33-12 11 1 16 7 12 14-5 8-20 12-34 9-8-1-13-5-11-11Z"/>
                <path class="afree-bird-belly" d="M26 46c10 2 31 1 41-5 1 2 0 6-5 9-11 7-27 6-36-4Z"/>
                <path class="afree-bird-folded" d="M26 43c7-9 21-13 34-8-4 5-11 8-16 10l-14 3Z"/>
                <path class="afree-bird-feather-shade" d="M31 43c8-5 18-7 26-7-5 5-16 9-26 10Z"/>
                <path class="afree-bird-quills" d="M29 43c7 0 17-4 20-7m-17 9c7-1 16-5 22-8m-19 9c7-1 13-4 18-7"/>
                <g class="afree-bird-head">
                    <path class="afree-bird-body" d="M55 41c0-7 3-11 6-15 4-6 10-8 15-4 5 4 4 9 1 13-3 6-12 7-22 6Z"/>
                    <path class="afree-bird-belly" d="M60 39c4-7 10-10 18-10-1 8-10 12-18 10Z"/>
                    <path class="afree-bird-beak" d="m78 26 10 3-10 3 1-2-2-1Z"/>
                    <path class="afree-bird-eye-line" d="M68 25c3-1 5-1 7 0"/>
                    <circle class="afree-bird-eye" cx="74" cy="27" r="2"/><circle cx="74.6" cy="26.3" r=".7" fill="#fff"/>
                </g>
            </g>
        </svg>
    </span>
</template>
</div>
<script src="{{ asset('js/afree-birds.js') }}?v=9" defer></script>
