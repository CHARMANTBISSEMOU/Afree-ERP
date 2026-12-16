<summary>
    @include('afree::modules.photo-icon', ['name' => $photo, 'moduleId' => $photoModuleId ?? null, 'size' => 26])
    <span>{{ $text }}</span>
    <svg class="disclosure-chevron" width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m3 6 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
</summary>
