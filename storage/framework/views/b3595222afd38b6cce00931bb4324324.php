<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo e(config('app.name')); ?></title><link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>"></head>
<body class="guest"><main class="auth-card">
<span class="brand"><?php echo e(config('app.name')); ?></span>
<p>Track jobs, match them to your profile, and manage your applications in one place.</p>
<?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->guard()->check()): ?> <a class="btn" href="<?php echo e(route('dashboard')); ?>">Open dashboard</a>
<?php else: ?> <a class="btn" href="<?php echo e(route('login')); ?>">Sign in</a> <a class="btn secondary" href="<?php echo e(route('register')); ?>">Create account</a> <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
</main></body></html>
<?php /**PATH /home/emam-medhat/Downloads/globaljobhunter-source-a6d3d403 (1)/resources/views/welcome.blade.php ENDPATH**/ ?>