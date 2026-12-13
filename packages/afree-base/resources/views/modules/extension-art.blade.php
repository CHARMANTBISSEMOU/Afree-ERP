@php($tone = match($extensionId) {'afree_billing'=>'plum','afree_catalog'=>'ink','afree_crm'=>'mint','afree_hr'=>'ink','afree_partners'=>'mint','afree_purchases'=>'sand','afree_reports'=>'mint','afree_sales'=>'plum','afree_stock'=>'sand',default=>'ink'})
@php($extensionPhoto = in_array($extensionId,['afree_partners','afree_catalog','afree_stock','afree_sales','afree_purchases','afree_crm','afree_billing','afree_hr','afree_reports'],true) ? 'images/afree/extensions/'.$extensionId.'.webp' : null)
<div class="extension-art tone-{{ $tone }}{{ $extensionPhoto ? ' extension-art-photo' : '' }}" aria-hidden="true">
@if($extensionPhoto)
<img src="{{ asset($extensionPhoto) }}" alt="" width="544" height="306" decoding="async">
@else
<svg viewBox="0 0 200 112" fill="none" focusable="false">
<ellipse cx="101" cy="98" rx="57" ry="7" fill="var(--extension-fill)" stroke="none" opacity=".65"/>
<path d="M30 46h10m-5-5v10m123-19h12m-6-6v12m-3 40h6" opacity=".42"/>
<g stroke-linecap="round" stroke-linejoin="round">
@switch($extensionId)
@case('afree_billing')
<path d="M53 20h72l21 21v48H53z" fill="#fdfaff"/><path d="M124 20v22h22M69 49h35m-35 13h48m-48 12h26"/><circle cx="137" cy="75" r="15" fill="var(--extension-fill)"/><path d="m131 75 4 4 8-8"/>
@break
@case('afree_catalog')
<path d="M54 21h78a7 7 0 0 1 7 7v60H59a11 11 0 0 1-11-11V27a6 6 0 0 1 6-6z" fill="#f8fdff"/><path d="M48 76a10 10 0 0 1 10-10h81m-60-28h33m-33 14h25M63 23v43"/><path d="M137 50h19v27l-9-6-10 6z" fill="var(--extension-fill)"/>
@break
@case('afree_crm')
<path d="M56 67V23h81v39H91L72 77V62H56z" fill="#f9fffd"/><path d="M72 37h47M72 48h31"/><path d="M108 73h46v17h-12v8l-12-8h-22z" fill="var(--extension-fill)"/><circle cx="49" cy="84" r="9" fill="var(--extension-fill)"/>
@break
@case('afree_hr')
<rect x="46" y="23" width="104" height="64" rx="10" fill="#f8fdff"/><circle cx="75" cy="49" r="9" fill="var(--extension-fill)"/><path d="M59 73c2-15 30-15 32 0m13-29h29m-29 12h22m-22 12h17"/><path d="M91 15h15v15H91z" fill="var(--extension-fill)"/>
@break
@case('afree_partners')
<circle cx="76" cy="41" r="16" fill="#f9fffd"/><circle cx="124" cy="41" r="16" fill="#f9fffd"/><path d="M43 82c3-30 62-30 65 0zm61 0c3-24 46-25 51 0z" fill="var(--extension-fill)"/><path d="M93 40h13"/>
@break
@case('afree_purchases')
<path d="M54 29h88l-10 40H67z" fill="#fffdf9"/><path d="M42 19h12l13 50-7 11h78M75 42h52m-45 13h41"/><circle cx="75" cy="88" r="6" fill="var(--extension-fill)"/><circle cx="123" cy="88" r="6" fill="var(--extension-fill)"/>
@break
@case('afree_reports')
<rect x="45" y="24" width="111" height="64" rx="9" fill="#f9fffd"/><path d="M58 40h85m-79 36h72"/><path d="M70 64h10v12H70zm20-8h10v20H90zm20-7h10v27h-10z" fill="var(--extension-fill)"/><path d="m121 51 9-9 9 2"/>
@break
@case('afree_sales')
<path d="M48 30h58l34 29-34 28H48z" fill="#fdfaff"/><circle cx="106" cy="59" r="5" fill="var(--extension-fill)"/><path d="M64 49h26m-26 12h16m26-2c19-21 22-38 42-38 15 0 16 26-3 31"/>
@break
@case('afree_stock')
<path d="m50 62 23-13 24 13v25L73 99 50 87zm51 0 23-13 24 13v25l-24 12-23-12z" fill="#fffdf9"/><path d="m76 28 23-12 24 12v23L99 63 76 51z" fill="var(--extension-fill)"/><path d="m50 62 23 12 24-12m-24 12v25m28-37 23 12 24-12m-24 12v25M76 28l23 12 24-12M99 40v23"/>
@break
@default
<path d="m50 38 50-20 50 20v36l-50 20-50-20z" fill="var(--extension-fill)"/><path d="m50 38 50 20 50-20m-50 20v36"/>
@endswitch
</g></svg>
@endif
</div>