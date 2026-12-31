<?php
/**
 * Appearance settings panel (UI style, accent, mode, corners, density).
 * Behaviour lives in assets/js/appearance.js; styles in assets/css/themes.css.
 */
$ap_styles = [
    'plain' => 'Plain',
    'glass' => 'Glass',
    'soft' => 'Soft',
    'bold' => 'Bold',
    'material' => 'Material',
    'neon' => 'Neon',
];
$ap_accents = [
    'amber' => 'Amber',
    'blue' => 'Blue',
    'emerald' => 'Emerald',
    'violet' => 'Violet',
    'rose' => 'Rose',
    'teal' => 'Teal',
];
$ap_segments = [
    'mode' => ['Mode', ['light' => 'Light', 'dark' => 'Dark', 'system' => 'System']],
    'corners' => ['Corners', ['default' => 'Style default', 'sharp' => 'Sharp', 'round' => 'Round']],
    'density' => ['Spacing', ['comfortable' => 'Comfortable', 'compact' => 'Compact']],
];
?>
<div class="offcanvas offcanvas-end appearance-panel d-print-none" id="appearancePanel" tabindex="-1" data-bs-scroll="true" data-bs-backdrop="false" aria-labelledby="appearancePanelTitle">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title" id="appearancePanelTitle">Appearance</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close appearance settings"></button>
    </div>
    <div class="offcanvas-body">
        <fieldset class="ap-group">
            <legend>UI style</legend>
            <div class="ap-styles">
                <?php foreach ($ap_styles as $ap_value => $ap_label) { ?>
                    <label class="ap-style">
                        <input type="radio" name="appearance_ui" value="<?php echo $ap_value; ?>">
                        <span class="ap-thumb" data-preview="<?php echo $ap_value; ?>" aria-hidden="true">
                            <span class="ap-thumb-side"></span>
                            <span class="ap-thumb-card"><span class="ap-thumb-line"></span><span class="ap-thumb-btn"></span></span>
                        </span>
                        <span class="ap-style-name"><?php echo $ap_label; ?></span>
                    </label>
                <?php } ?>
            </div>
        </fieldset>

        <fieldset class="ap-group">
            <legend>Accent colour</legend>
            <div class="ap-accents">
                <?php foreach ($ap_accents as $ap_value => $ap_label) { ?>
                    <label class="ap-accent" title="<?php echo $ap_label; ?>">
                        <input type="radio" name="appearance_accent" value="<?php echo $ap_value; ?>" aria-label="<?php echo $ap_label; ?>">
                        <span class="ap-swatch" data-accent="<?php echo $ap_value; ?>"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
                    </label>
                <?php } ?>
            </div>
            <div class="ap-custom">
                <input type="color" id="appearanceCustomAccent" value="#d97706">
                <label for="appearanceCustomAccent">Pick your own colour</label>
            </div>
        </fieldset>

        <?php foreach ($ap_segments as $ap_name => [$ap_legend, $ap_options]) { ?>
            <fieldset class="ap-group" id="appearance<?php echo ucfirst($ap_name); ?>">
                <legend><?php echo $ap_legend; ?></legend>
                <div class="ap-segment">
                    <?php foreach ($ap_options as $ap_value => $ap_label) { ?>
                        <label>
                            <input type="radio" name="appearance_<?php echo $ap_name; ?>" value="<?php echo $ap_value; ?>">
                            <span><?php echo $ap_label; ?></span>
                        </label>
                    <?php } ?>
                </div>
                <?php if ($ap_name === 'mode') { ?>
                    <p class="ap-note" id="appearanceModeNote" hidden>Neon is always dark. Choose another style to use light mode.</p>
                <?php } ?>
            </fieldset>
        <?php } ?>
    </div>
    <div class="ap-footer">
        <p class="ap-note" id="appearanceStatus" role="status">Changes are saved on this browser only.</p>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="appearanceReset">Reset to default</button>
    </div>
</div>
