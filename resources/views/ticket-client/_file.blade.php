<a class="tc-file" href="{{ route('ticket-client.files.download', $file->id) }}">
    <span class="tc-file__icon">{{ \Illuminate\Support\Str::limit(pathinfo($file->filename, PATHINFO_EXTENSION), 4, '') ?: 'doc' }}</span>
    <span>
        <span class="tc-file__name">{{ $file->filename }}</span>
        @isset($caption)<small class="tc-muted" style="display:block">{{ $caption }}</small>@endisset
    </span>
</a>
