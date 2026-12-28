{{-- The numbered steps of a sequence. Takes the Alpine expression $steps: strings whose second line holds when, who and what if overdue. --}}
<ol class="chat-steps">
    <template x-for="(step, stepIdx) in {{ $steps }}" :key="stepIdx">
        <li>
            <span x-text="step.split('\n')[0]"></span>
            <template x-if="step.includes('\n')">
                <small x-text="step.split('\n')[1]"></small>
            </template>
        </li>
    </template>
</ol>
