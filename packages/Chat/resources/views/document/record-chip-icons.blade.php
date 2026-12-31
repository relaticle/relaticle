{{-- The scripts draw a chip with the same icons as RecordChipRenderer, so a streamed reply and a reloaded one look alike. --}}
<script>
    window.RECORD_CHIP_ICONS = @js(\Relaticle\Chat\Support\RecordChipRenderer::chipIcons());
    window.PROPOSAL_ICONS = @js(\Relaticle\Chat\Support\RecordChipRenderer::icons());
    window.ATTRIBUTE_ICONS = @js(\Relaticle\Chat\Support\AttributeIcon::paths());
</script>
