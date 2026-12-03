<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title ?? config('app.name')); ?></title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
    <?php echo \Livewire\Mechanisms\FrontendAssets\FrontendAssets::styles(); ?>

</head>
<body class="guest">
    <main class="auth-card">
        <a href="<?php echo e(route('home')); ?>" class="brand"><span class="logo">G</span><?php echo e(config('app.name')); ?></a>
        <?php echo e($slot); ?>

    </main>
    <?php echo \Livewire\Mechanisms\FrontendAssets\FrontendAssets::scripts(); ?>

</body>
</html>
<?php /**PATH /home/emam-medhat/Downloads/globaljobhunter-source-a6d3d403 (1)/resources/views/layouts/guest.blade.php ENDPATH**/ ?>