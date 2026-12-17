@if ($comment->attachments->isNotEmpty())
    <ul class="mt-2 space-y-1">
        @foreach ($comment->attachments as $file)
            <li class="flex items-center gap-2 text-xs">
                <i data-lucide="paperclip" class="w-3.5 h-3.5 text-gray-400"></i>
                <a class="link truncate" href="{{ route('attachments.download', $file) }}">{{ $file->original_name }}</a>
                <span class="text-[11px] text-gray-500">{{ $file->humanSize() }}</span>
            </li>
        @endforeach
    </ul>
@endif
