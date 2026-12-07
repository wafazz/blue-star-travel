<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\User;
use App\Jobs\SendTestPush;
use App\Services\AgentTreeService;
use App\Services\TierService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function __construct(private AgentTreeService $tree, private TierService $tiers) {}

    const TIERS = User::TIERS;
    const STATUSES = ['active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended'];

    public function index(Request $request)
    {
        $query = User::where('role', 'agent')
            ->with('wallet', 'referrer')
            ->withCount('referrals as direct_downlines')
            ->withCount('pushSubscriptions')
            ->withSum(['agentBookings as sales_total' => fn ($q) => $q->whereIn('status', Booking::SOLD_STATUSES)], 'total_amount');

        if ($search = trim((string) $request->get('q'))) {
            $query->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('agent_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($tier = $request->get('tier')) {
            $query->where('agent_tier', $tier);
        }
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        $agents = $query->orderBy('agent_code')->paginate(15)->withQueryString();

        $kpis = [
            'total'         => User::where('role', 'agent')->count(),
            'active'        => User::where('role', 'agent')->where('status', 'active')->count(),
            'pending'       => User::where('role', 'agent')->where('status', 'pending')->count(),
            'wallet_total'  => (float) \App\Models\Wallet::whereHas('user', fn ($q) => $q->where('role', 'agent'))->sum('balance'),
            'pending_comm'  => (float) Commission::where('status', 'pending')->where('is_orphan', false)->where('is_hq', false)->sum('amount'),
        ];

        $tierRules = $this->tiers->rules();
        $period    = $this->tiers->currentPeriod();

        return view('manage.agents.index', compact('agents', 'kpis', 'tierRules', 'period'));
    }

    public function create()
    {
        return view('manage.agents.form', [
            'nextCode' => User::nextAgentCode(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'       => ['required', 'string', 'max:120'],
            'email'      => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone'      => ['nullable', 'string', 'max:30'],
            'password'   => ['required', 'string', 'min:8'],
            'agent_tier' => ['required', 'in:' . implode(',', array_keys(self::TIERS))],
            'status'     => ['required', 'in:' . implode(',', array_keys(self::STATUSES))],
            'upline'     => ['nullable', 'string', 'max:20'],
        ]);

        $upline = null;
        if (! empty($data['upline'])) {
            $upline = User::where('role', 'agent')->where('agent_code', $data['upline'])->first();
            if (! $upline) {
                return back()->withInput()->withErrors(['upline' => 'No agent found with code ' . $data['upline'] . '.']);
            }
        }

        $agent = DB::transaction(function () use ($data, $upline) {
            $agent = User::create([
                'name'       => $data['name'],
                'email'      => $data['email'],
                'phone'      => $data['phone'] ?? null,
                'role'       => 'agent',
                'status'     => $data['status'],
                'agent_code' => User::nextAgentCode(),
                'agent_tier' => $data['agent_tier'],
                'password'   => bcrypt($data['password']),
            ]);
            $this->tree->register($agent, $upline);

            return $agent;
        });

        return redirect()->route('manage.agents.show', $agent)->with('ok', "Agent {$agent->agent_code} created.");
    }

    public function saveTierRules(Request $request)
    {
        $this->tiers->saveRules($request->input('rules', []));

        return back()->with('ok', 'Tier promotion rules saved.');
    }

    public function recalculate(Request $request)
    {
        $roll = $this->tiers->processPeriodRollover($request->user()); // applies period-based demotions if a period rolled over
        $promoted = $this->tiers->recalculateAll($request->user());

        $msg = "Recalculated — {$promoted} promoted";
        if ($roll['ran'] && ($roll['promoted'] || $roll['demoted'])) {
            $msg .= "; period {$roll['period']} maintenance: {$roll['demoted']} demoted, {$roll['promoted']} re-qualified up";
        }
        $msg .= '.';

        return back()->with('ok', $msg);
    }

    public function show(User $agent)
    {
        abort_unless($agent->role === 'agent', 404);

        $agent->load('wallet', 'referrer', 'referrals.wallet');

        $upline    = $this->tree->uplineChain($agent->id);
        $network   = $this->tree->downlineCount($agent->id);
        $bookings  = $agent->agentBookings()->with('customer', 'package')->latest()->limit(10)->get();
        $salesTotal = (float) $agent->agentBookings()->whereIn('status', Booking::SOLD_STATUSES)->sum('total_amount');
        $commissions = Commission::where('earner_id', $agent->id)->with('booking')->latest()->limit(10)->get();
        $commissionEarned = (float) Commission::where('earner_id', $agent->id)->whereIn('status', ['approved', 'paid'])->sum('amount');

        $tierIndex = array_search($agent->agent_tier, TierService::ORDER, true);
        $tierIndex = $tierIndex === false ? 0 : $tierIndex;
        $nextTier  = TierService::ORDER[$tierIndex + 1] ?? null;
        $tierRule  = $nextTier ? $this->tiers->rules()[$nextTier] : null;
        $tierProgress = $nextTier ? $this->tiers->progressFor($agent, $nextTier) : null;
        $period    = $this->tiers->currentPeriod();

        return view('manage.agents.show', compact(
            'agent', 'upline', 'network', 'bookings', 'salesTotal', 'commissions', 'commissionEarned',
            'nextTier', 'tierRule', 'tierProgress', 'period'
        ));
    }

    public function update(Request $request, User $agent)
    {
        abort_unless($agent->role === 'agent', 404);

        $data = $request->validate([
            'agent_tier' => ['required', 'in:' . implode(',', array_keys(self::TIERS))],
            'status'     => ['required', 'in:' . implode(',', array_keys(self::STATUSES))],
        ]);
        $agent->update($data);

        return back()->with('ok', "Agent {$agent->agent_code} updated.");
    }

    /** HQ sets a new password for an agent who is locked out, and signs them out everywhere. */
    public function resetPassword(Request $request, User $agent)
    {
        abort_unless($agent->role === 'agent', 404);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        DB::transaction(function () use ($agent, $data) {
            // `password` is cast as hashed on the model. A new remember token kills "remember me" cookies.
            $agent->forceFill([
                'password'       => $data['password'],
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $agent->id)->delete();
        });

        Log::info('agent.password_reset', ['agent_id' => $agent->id, 'by_user_id' => $request->user()->id]);

        return back()->with('ok', "Password reset for agent {$agent->agent_code}. They have been signed out everywhere.");
    }

    /** HQ test button: push a "working" message to one agent (agent_id) or to every agent with a device. */
    public function pushTest(Request $request)
    {
        $data = $request->validate(['agent_id' => ['nullable', 'integer', 'exists:users,id']]);

        $agents = User::where('role', 'agent')
            ->whereHas('pushSubscriptions')
            ->when(! empty($data['agent_id']), fn ($q) => $q->whereKey($data['agent_id']))
            ->get();

        if ($agents->isEmpty()) {
            return back()->withErrors(['push' => 'No enabled device found for that selection.']);
        }

        foreach ($agents as $agent) {
            SendTestPush::dispatch($agent->id);
        }

        return back()->with('ok', "Test push queued for {$agents->count()} agent(s).");
    }
}
