<?php
// Reusable stepper component for job creation wizard
// Usage: include('partials/job_stepper.php', ['currentStep' => 1]);
?>
<div class="glass-card p-6 mb-8">
    <div class="flex items-center justify-between mb-8">
        <div class="flex items-center">
            <?php for ($i = 1; $i <= 4; $i++): ?>
                <div class="step-indicator <?= $i < $currentStep ? 'completed' : ($i == $currentStep ? 'active' : 'inactive') ?>">
                    <?php if ($i < $currentStep): ?>
                        <i class="fas fa-check"></i>
                    <?php else: ?>
                        <?= $i ?>
                    <?php endif; ?>
                </div>
                <?php if ($i < 4): ?>
                    <div class="step-line <?= $i < $currentStep ? 'active' : '' ?>"></div>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <div class="text-sm text-slate-600">
            <span class="font-medium text-blue-600">Step <?= $currentStep ?> of 4</span>
            <?php if ($currentStep == 1): ?>
                • Overview
            <?php elseif ($currentStep == 2): ?>
                • Job Details
            <?php elseif ($currentStep == 3): ?>
                • Skills & Location
            <?php elseif ($currentStep == 4): ?>
                • Publish
            <?php endif; ?>
        </div>
    </div>
    
    <div class="text-center mb-2">
        <h3 class="text-xl font-bold text-slate-900">
            <?php if ($currentStep == 1): ?>
                Job Overview
            <?php elseif ($currentStep == 2): ?>
                Job Description & Requirements
            <?php elseif ($currentStep == 3): ?>
                Skills & Location Details
            <?php elseif ($currentStep == 4): ?>
                Review & Publish
            <?php endif; ?>
        </h3>
        <p class="text-slate-600">
            <?php if ($currentStep == 1): ?>
                Start by creating a draft with basic information
            <?php elseif ($currentStep == 2): ?>
                Tell candidates about the role and what you're looking for
            <?php elseif ($currentStep == 3): ?>
                Define candidate requirements and location
            <?php elseif ($currentStep == 4): ?>
                Final review and distribution to job boards
            <?php endif; ?>
        </p>
    </div>
</div>