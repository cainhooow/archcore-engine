<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Bounded, short-lived protection for this plugin's forms and recovery mail. */
class MundoMAuthGuard
{
    const STATE = 'mundom_auth_guard';
    const LOCK = 'mundom_auth_guard_lock';
    const TICK = 'mundom_auth_recovery_tick';
    const CLEANUP = 'mundom_auth_guard_cleanup';
    const WINDOW = 600;
    const MAX_RATES = 512;
    const MAX_JOBS = 50;
    const JOB_TTL = 1800;

    public function __construct()
    {
        add_filter('cron_schedules', static function ($schedules) {
            $schedules['mundom_auth_minute'] = ['interval' => 60, 'display' => 'Recuperação MundoM (1 minuto)'];
            return $schedules;
        });
        add_action(self::CLEANUP, [$this, 'cleanup']);
    }

    private function key($value)
    {
        // Rotating HMACs: no addresses, usernames or IPs in rate-limit storage.
        return hash_hmac('sha256', gmdate('Y-m-d') . '|' . $value, wp_salt('auth'));
    }

    private function source()
    {
        // The web server owns REMOTE_ADDR. Never trust visitor-supplied proxy headers.
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($ip)) : 'unknown';
    }

    private function lock()
    {
        global $wpdb;
        $lease = (time() + 10) . ':' . wp_generate_uuid4();
        if (add_option(self::LOCK, $lease, '', false)) {
            return $lease;
        }
        $old = get_option(self::LOCK);
        if (is_string($old) && (int) $old < time()) {
            // Compare-and-delete prevents removing a different request's lease.
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $old));
            wp_cache_delete(self::LOCK, 'options');
            if (add_option(self::LOCK, $lease, '', false)) {
                return $lease;
            }
        }
        return false;
    }

    private function unlock($lease)
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $lease));
        wp_cache_delete(self::LOCK, 'options');
    }

    private function state()
    {
        wp_cache_delete(self::STATE, 'options');
        // Cron may be autoloaded: refresh both caches after acquiring the mutex.
        // Another worker can remove an idle tick after this request bootstrapped.
        wp_cache_delete('cron', 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        $state = get_option(self::STATE, []);
        $state = is_array($state) ? $state : [];
        $state += ['rates' => [], 'jobs' => [], 'busy' => 0];
        $now = time();
        foreach ($state['rates'] as $key => $rate) {
            if ($rate['until'] <= $now) {
                unset($state['rates'][$key]);
            }
        }
        foreach ($state['jobs'] as $key => $job) {
            if ($job['created'] + self::JOB_TTL <= $now) {
                unset($state['jobs'][$key]);
            }
        }
        return $state;
    }

    private function save($state)
    {
        update_option(self::STATE, $state, false);
        if ($state['jobs'] && !wp_next_scheduled(self::TICK)) {
            $scheduled = wp_schedule_event(time(), 'mundom_auth_minute', self::TICK, [], true);
            if (is_wp_error($scheduled) || !$scheduled) {
                error_log('MundoM Auth: falha ao rearmar recuperação de senha.');
            }
        }
        if (!wp_next_scheduled(self::CLEANUP)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP);
        }
    }

    public function allow($action, $identity)
    {
        $lease = $this->lock();
        if (!$lease) {
            return false;
        }
        try {
            $state = $this->state();
            $identity = strtolower(trim($identity));
            $rules = [$action . '|pair|' . $this->source() . '|' . $identity => $action === 'login' ? 10 : 3];
            // Generous source budgets for NATs; login has no IP-wide account lock.
            if ($action !== 'login') {
                $rules[$action . '|source|' . $this->source()] = 60;
            }
            if ($action === 'recovery') {
                $rules[$action . '|target|' . $identity] = 3;
            }
            $allowed = true;
            foreach ($rules as $scope => $limit) {
                if (($state['rates'][$this->key($scope)]['count'] ?? 0) >= $limit) {
                    $allowed = false;
                }
            }
            if ($allowed) {
                foreach ($rules as $scope => $limit) {
                    $key = $this->key($scope);
                    if (!isset($state['rates'][$key])) {
                        if (count($state['rates']) >= self::MAX_RATES) {
                            // Evict oldest rather than lock out new legitimate identities.
                            array_shift($state['rates']);
                        }
                        $state['rates'][$key] = ['count' => 0, 'until' => time() + self::WINDOW];
                    }
                    ++$state['rates'][$key]['count'];
                }
            }
            $this->save($state);
            return $allowed;
        } finally {
            $this->unlock($lease);
        }
    }

    public function login_succeeded($identity)
    {
        $lease = $this->lock();
        if (!$lease) {
            return;
        }
        try {
            $state = $this->state();
            unset($state['rates'][$this->key('login|pair|' . $this->source() . '|' . strtolower(trim($identity)))]);
            $this->save($state);
        } finally {
            $this->unlock($lease);
        }
    }

    public function enqueue($email)
    {
        if (!is_string($email) || strlen($email) > 254 || !is_email($email)) {
            return false;
        }
        $lease = $this->lock();
        if (!$lease) {
            return false;
        }
        try {
            $state = $this->state();
            // Stable only while queued, including retries and worker execution.
            $key = hash_hmac('sha256', strtolower($email), wp_salt('auth'));
            if (!isset($state['jobs'][$key])) {
                if (count($state['jobs']) >= self::MAX_JOBS) {
                    $this->save($state);
                    return false;
                }
                $state['jobs'][$key] = ['email' => $email, 'created' => time(), 'attempts' => 0, 'next' => time()];
            }
            // One recurring watchdog survives a worker crash; never one cron job per address.
            if (!wp_next_scheduled(self::TICK)) {
                $scheduled = wp_schedule_event(time(), 'mundom_auth_minute', self::TICK, [], true);
                if (is_wp_error($scheduled) || !$scheduled) {
                    error_log('MundoM Auth: falha ao agendar recuperação de senha.');
                    return false;
                }
            }
            $this->save($state);
            return true;
        } finally {
            $this->unlock($lease);
        }
    }

    public function run($deliver)
    {
        $lease = $this->lock();
        if (!$lease) {
            return;
        }
        $batch = [];
        $owner = wp_generate_uuid4();
        try {
            $state = $this->state();
            if ($state['busy'] > time()) {
                return;
            }
            foreach ($state['jobs'] as $key => $job) {
                if ($job['next'] <= time()) {
                    if ($job['attempts'] >= 2) {
                        unset($state['jobs'][$key]);
                        continue;
                    }
                    ++$state['jobs'][$key]['attempts'];
                    $state['jobs'][$key]['next'] = time() + 60;
                    $state['jobs'][$key]['owner'] = $owner;
                    $batch[$key] = $state['jobs'][$key];
                    if (count($batch) === 5) {
                        break;
                    }
                }
            }
            $state['busy'] = time() + 300;
            $state['worker'] = $owner;
            $this->save($state);
        } finally {
            $this->unlock($lease);
        }
        foreach ($batch as $key => $job) {
            try {
                $sent = $deliver($job['email']);
            } catch (Throwable $error) {
                $sent = false;
            }
            $lease = $this->lock();
            if (!$lease) {
                continue; // Watchdog retries or discards within the fixed TTL/attempt budget.
            }
            try {
                $state = $this->state();
                if (($state['jobs'][$key]['owner'] ?? '') === $owner && ($sent || $job['attempts'] >= 2)) {
                    unset($state['jobs'][$key]);
                }
                $this->save($state);
            } finally {
                $this->unlock($lease);
            }
            if (!$sent) {
                error_log('MundoM Auth: falha no envio da recuperação; repetição limitada a duas tentativas.');
            }
        }
        $lease = $this->lock();
        if ($lease) {
            try {
                $state = $this->state();
                // Do not release another worker's lease after a long transport timeout.
                if (($state['worker'] ?? '') === $owner) {
                    $state['busy'] = 0;
                }
                if (!$state['jobs']) {
                    wp_clear_scheduled_hook(self::TICK);
                }
                $this->save($state);
            } finally {
                $this->unlock($lease);
            }
        }
    }

    public function cleanup()
    {
        $lease = $this->lock();
        if (!$lease) {
            return;
        }
        try {
            $state = $this->state();
            if (!$state['rates'] && !$state['jobs'] && $state['busy'] <= time()) {
                delete_option(self::STATE);
                wp_clear_scheduled_hook(self::CLEANUP);
                wp_clear_scheduled_hook(self::TICK);
            } else {
                $this->save($state);
            }
        } finally {
            $this->unlock($lease);
        }
    }
}
