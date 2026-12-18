// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

/**
 * @title VeyrixCore — fully on-chain VEYRIX slot platform (BSC Testnet, Mock USDT).
 *
 * No owner, no admin, no pause, no upgrade, no claim. Every income is pushed to
 * the member's wallet automatically. The only special address is `company`
 * (member id 1, root of every sponsor chain), which only RECEIVES money.
 *
 * Rules (Veyrix_Project_Report.pdf + client decisions, 2026-12-17):
 *  - 15 slots, bought in order (Slot N after N-1), each once. Slot 16 = Open-End, not sold.
 *  - SHARED binary tree per slot (client decision 2026-12-18): a tree starts at a
 *    "top" ID and is filled top -> bottom, left -> right (breadth first), whoever
 *    the sponsor is. A new ID goes to the first empty spot of the tree holding
 *    the sponsor's active ID; if the sponsor has no ID of that slot, the nearest
 *    upline's. No upline with that slot -> the ID starts a new tree (top).
 *    Each ID's own 4 levels below it = 30 spots (L1 2, L2 4, L3 8, L4 16).
 *  - Every ID (purchase or rebirth), value V:
 *      40%   direct  -> buyer's sponsor (company if none)
 *      2.5 / 5 / 10 / 20% -> the 1st..4th ID above it in the tree (parent,
 *            grand-parent, ...). Missing upline -> company.
 *      9.5%  reserved for pools (Salary 4 x 1%, Reward 2%, Lottery 1% weekly;
 *            One Stroke 2.5% daily)
 *      rest  -> company (13% when all uplines exist)
 *  - Rebirth: an ID's 20% from its Level-4 spots 12..16 is held as a rebirth
 *    fund (= 1 slot). When all 30 spots below it are filled, a new ID of the
 *    same slot is created for the owner (unlimited). The rebirth ID starts a NEW
 *    empty tree (top); the old ID stays where it is. Later directs of the owner
 *    go to the new tree; members whose sponsor's active ID is still in the old
 *    tree keep filling the old tree (Level 5 and deeper of the old top).
 *  - Weekly business = value of all IDs (paid + rebirth) created Monday 00:00
 *    UTC .. Sunday. Day = 00:00 UTC.
 *  - Weekly Salary: 4 stages (10/30/60/100 lifetime directs), 1% each, equal
 *    split, max 16 payouts per stage per member.
 *  - Weekly Reward: top 3 by NEW directs of that week (min 2): 1% / 0.6% / 0.4%.
 *    Tie: who reached the count first ranks higher.
 *  - Weekly Lottery: holders of Slot 1 + 2, one winner takes 1%.
 *  - One Stroke: Slots 1..7 bought together (member with no slot). Daily 2.5%
 *    of the day's business, equal split, until 2x the bundle (gross).
 *  - 5% of every payout to a member goes to company; company's own income has no fee.
 *
 * Solvency: balance == totalFunds + reservedOpen + queued + totalUnpaid
 * (checked by scripts/sim). Only external calls are to the immutable USDT.
 */
contract VeyrixCore {
    // ------------------------------------------------------------------ constants
    uint256 private constant BPS = 10_000;
    uint256 public constant PAYOUT_FEE_BPS = 500; // 5% of every member payout -> company
    uint256 public constant DIRECT_BPS = 4_000; // 40%
    uint256 public constant POOL_RESERVE_BPS = 950; // 4% salary + 2% reward + 1% lottery + 2.5% one stroke
    uint256 public constant WEEK_POOL_BPS = 700; // the weekly part of the reserve
    uint256 public constant SALARY_BPS = 100; // per stage
    uint256 public constant ONE_STROKE_BPS = 250;
    uint256 public constant LOTTERY_BPS = 100;
    uint256 public constant MAX_SLOT = 15;
    uint256 public constant TREE_PLACES = 30;
    uint256 public constant REBIRTH_FROM_L4 = 12; // Level-4 spots 12..16 fund the rebirth
    uint256 public constant SALARY_MAX_WEEKS = 16;
    uint256 public constant MIN_REWARD_DIRECTS = 2;
    uint256 public constant ONE_STROKE_SLOTS = 7;
    uint256 public constant MAX_UPLINE_SEARCH = 256; // sponsor-chain steps when looking for a tree
    uint256 private constant REBIRTHS_PER_TX = 3;
    uint256 private constant QUEUE_STEPS_PER_TX = 6;

    uint8 private constant KIND_DIRECT = 1;
    uint8 private constant KIND_LEVEL = 2;
    uint8 private constant KIND_SALARY = 3;
    uint8 private constant KIND_ONE_STROKE = 4;
    uint8 private constant KIND_REWARD = 5;
    uint8 private constant KIND_LOTTERY = 6;
    uint8 private constant KIND_RETRY = 7;

    // ------------------------------------------------------------------ immutables
    address public immutable usdt;
    address public immutable company;
    uint256 public immutable unit; // 10 ** decimals

    // ------------------------------------------------------------------ members
    struct Member {
        address sponsor;
        uint32 id;
        uint8 maxSlot;
        uint32 directs; // lifetime directs that bought at least one slot
    }

    mapping(address => Member) public members;
    mapping(uint32 => address) public memberById;
    uint32 public memberCount;

    // ------------------------------------------------------------------ IDs / trees
    struct Node {
        address owner;
        uint32 top; // top ID of the tree this ID sits in (itself when it is a top)
        uint32 parent; // ID directly above (0 = this is a top)
        uint32 index; // breadth-first index in the tree (0 = top; children 2i+1, 2i+2)
        uint8 slot;
        uint8 filled; // spots filled in the 4 levels below this ID (max 30)
        uint8 l4; // spots filled on Level 4 below this ID (max 16)
        uint16 cycle; // 1 = purchase, 2.. = rebirths
        uint128 fund; // rebirth fund held
    }

    Node[] private _nodes; // index 0 unused
    mapping(address => mapping(uint256 => uint32)) public activeNode; // member => slot => current ID
    mapping(uint32 => uint32[]) private _tree; // top => IDs in breadth-first order

    // ------------------------------------------------------------------ periods & money
    mapping(uint256 => uint256) public weekBusiness;
    mapping(uint256 => uint256) public dayBusiness;
    uint256 public lastClosedWeek;
    uint256 public lastClosedDay;

    uint256 public totalFunds; // rebirth funds held
    uint256 public reservedOpen; // pool money of periods not closed yet
    uint256 public queued; // pool money waiting in the payout queue
    uint256 public totalUnpaid; // failed member transfers, retried by payUnpaid()
    mapping(address => uint256) public unpaid;
    uint256 private _companyAcc; // company money of the running tx, sent once at the end

    // ------------------------------------------------------------------ pools
    struct Salary {
        uint32 reachedWeek;
        uint8 paid;
        bool done;
    }

    mapping(uint256 => address[]) private _stageList; // stage => members
    mapping(uint256 => mapping(address => Salary)) public salary;
    uint256[5] public stageActive;

    mapping(uint256 => mapping(address => uint32)) public weekDirects; // week => member => new directs
    mapping(uint256 => address[3]) private _top; // week => top 3

    address[] public lotteryEntrants; // members holding Slot 1 + 2

    struct Stroke {
        uint128 earned; // gross
        uint32 day;
        bool active;
    }

    address[] private _strokeList;
    mapping(address => Stroke) public oneStroke;
    uint256 public strokeActive;

    // ------------------------------------------------------------------ queue
    struct Job {
        uint8 kind; // KIND_SALARY or KIND_ONE_STROKE
        uint8 stage;
        uint32 period; // week or day
        uint32 cursor;
        uint32 end;
        uint128 share;
        uint128 left;
    }

    Job[] private _jobs;
    uint256 public jobHead;
    uint32[] private _rebirthQueue;
    uint256 public rebirthHead;

    uint256 private _lock = 1;

    // ------------------------------------------------------------------ events
    event Registered(address indexed member, address indexed sponsor, uint32 id);
    event IdCreated(
        uint32 indexed id, address indexed owner, uint8 slot, uint16 cycle, uint32 top, uint32 parent, uint32 index, uint256 value
    );
    event Payout(address indexed to, uint8 indexed kind, uint8 level, uint32 ref, uint256 gross, uint256 net);
    event RebirthFunded(uint32 indexed node, uint32 indexed fromId, uint256 amount);
    event OneStrokeJoined(address indexed member);
    event PeriodClosed(bool indexed week, uint256 indexed period, uint256 business);
    event TransferFailed(address indexed to, uint256 amount);

    error Reentrancy();
    error AlreadyRegistered();
    error UnknownSponsor();
    error NotRegistered();
    error WrongSlot();
    error PaymentFailed();
    error BadToken();
    error BadAddress();
    error NothingToPay();

    modifier nonReentrant() {
        if (_lock != 1) revert Reentrancy();
        _lock = 2;
        _;
        _lock = 1;
    }

    constructor(address usdt_, address company_) {
        if (usdt_ == address(0) || company_ == address(0)) revert BadAddress();
        (bool ok, bytes memory data) = usdt_.staticcall(abi.encodeWithSignature("decimals()"));
        if (!ok || data.length < 32) revert BadToken();
        uint256 dec = abi.decode(data, (uint256));
        if (dec < 4 || dec > 30) revert BadToken();
        usdt = usdt_;
        company = company_;
        unit = 10 ** dec;
        _nodes.push(); // id 0 = none
        lastClosedDay = block.timestamp / 1 days - 1;
        lastClosedWeek = _weekOf(block.timestamp) - 1;
        _addMember(company_, address(0));
    }

    // ================================================================== member actions

    /// Join under a registered sponsor (company is member id 1).
    function register(address sponsor) external nonReentrant {
        if (members[msg.sender].id != 0) revert AlreadyRegistered();
        if (members[sponsor].id == 0) revert UnknownSponsor();
        _addMember(msg.sender, sponsor);
    }

    /// Buy the next slot. Approve price(slot) USDT first.
    function buySlot(uint256 slot) external nonReentrant {
        Member storage m = members[msg.sender];
        if (m.id == 0) revert NotRegistered();
        if (slot != uint256(m.maxSlot) + 1 || slot > MAX_SLOT) revert WrongSlot();
        _closePeriods();
        uint256 value = price(slot);
        _pull(value);
        _bought(msg.sender, slot);
        _createId(msg.sender, slot, value, false);
        _work(REBIRTHS_PER_TX, QUEUE_STEPS_PER_TX);
        _flushCompany();
    }

    /// One Stroke: Slots 1..7 together, for a member with no slot. Approve oneStrokePrice() first.
    function buyOneStroke() external nonReentrant {
        Member storage m = members[msg.sender];
        if (m.id == 0) revert NotRegistered();
        if (m.maxSlot != 0) revert WrongSlot();
        _closePeriods();
        _pull(oneStrokePrice());
        for (uint256 s = 1; s <= ONE_STROKE_SLOTS; ++s) {
            _bought(msg.sender, s);
            _createId(msg.sender, s, price(s), false);
        }
        _strokeList.push(msg.sender);
        oneStroke[msg.sender] = Stroke(0, uint32(block.timestamp / 1 days), true);
        ++strokeActive;
        emit OneStrokeJoined(msg.sender);
        _work(REBIRTHS_PER_TX, QUEUE_STEPS_PER_TX / 2);
        _flushCompany();
    }

    /// Anyone: close finished days/weeks, create queued rebirths, pay queued pool payouts.
    function run(uint256 maxSteps) external nonReentrant {
        _closePeriods();
        _work(maxSteps, maxSteps);
        _flushCompany();
    }

    /// Anyone: retry a member's failed transfer.
    function payUnpaid(address who) external nonReentrant {
        uint256 amount = unpaid[who];
        if (amount == 0) revert NothingToPay();
        unpaid[who] = 0;
        totalUnpaid -= amount;
        emit Payout(who, KIND_RETRY, 0, 0, amount, amount);
        _send(who, amount);
    }

    // ================================================================== views

    function price(uint256 slot) public view returns (uint256) {
        if (slot == 0 || slot > MAX_SLOT) revert WrongSlot();
        uint256 whole;
        if (slot <= 4) whole = 10 << (slot - 1); // 10 20 40 80
        else if (slot <= 8) whole = 150 << (slot - 5); // 150 300 600 1200
        else if (slot == 9) whole = 2500;
        else if (slot == 10) whole = 5000;
        else whole = (slot - 10) * 10_000; // 10k 20k 30k 40k 50k
        return whole * unit;
    }

    function oneStrokePrice() public view returns (uint256 total) {
        for (uint256 s = 1; s <= ONE_STROKE_SLOTS; ++s) total += price(s);
    }

    function weekIndex() external view returns (uint256) {
        return _weekOf(block.timestamp);
    }

    function dayIndex() external view returns (uint256) {
        return block.timestamp / 1 days;
    }

    function idCount() external view returns (uint256) {
        return _nodes.length - 1;
    }

    function getId(uint32 id) external view returns (Node memory) {
        return _nodes[id];
    }

    /// The 30 spots of the 4 levels below an ID (0 = empty): [0..1] Level 1,
    /// [2..5] Level 2, [6..13] Level 3, [14..29] Level 4, each left -> right.
    function treeOf(uint32 id) external view returns (uint32[30] memory out) {
        Node storage n = _nodes[id];
        uint32[] storage t = _tree[n.top];
        uint256 len = t.length;
        uint256 o;
        for (uint256 d = 1; d <= 4; ++d) {
            uint256 width = 1 << d;
            uint256 start = (uint256(n.index) + 1) * width - 1; // first descendant on depth d
            for (uint256 i; i < width; ++i) {
                uint256 at = start + i;
                out[o++] = at < len ? t[at] : 0;
            }
        }
    }

    /// Number of IDs in the tree that starts at `top`.
    function treeSize(uint32 top) external view returns (uint256) {
        return _tree[top].length;
    }

    /// The ID at breadth-first `index` of the tree that starts at `top` (0 = empty).
    function treeAt(uint32 top, uint256 index) external view returns (uint32) {
        uint32[] storage t = _tree[top];
        return index < t.length ? t[index] : 0;
    }

    function topOfWeek(uint256 week) external view returns (address[3] memory who, uint32[3] memory directs) {
        who = _top[week];
        for (uint256 i; i < 3; ++i) directs[i] = weekDirects[week][who[i]];
    }

    function stageMembers(uint256 stage) external view returns (address[] memory) {
        return _stageList[stage];
    }

    function oneStrokeMembers() external view returns (address[] memory) {
        return _strokeList;
    }

    function lotteryCount() external view returns (uint256) {
        return lotteryEntrants.length;
    }

    function pending() external view returns (uint256 jobs, uint256 rebirths) {
        return (_jobs.length - jobHead, _rebirthQueue.length - rebirthHead);
    }

    /// What the contract must hold: rebirth funds + open pool reserves + queued + unpaid.
    function accounted() external view returns (uint256) {
        return totalFunds + reservedOpen + queued + totalUnpaid;
    }

    // ================================================================== internals: members

    function _addMember(address who, address sponsor) private {
        uint32 id = ++memberCount;
        members[who] = Member(sponsor, id, 0, 0);
        memberById[id] = who;
        emit Registered(who, sponsor, id);
    }

    /// Slot progress + the sponsor's direct counts (first slot) + lottery entry (Slot 2).
    function _bought(address who, uint256 slot) private {
        members[who].maxSlot = uint8(slot);
        if (slot == 2) lotteryEntrants.push(who);
        if (slot != 1) return;

        address sp = members[who].sponsor;
        if (sp == address(0)) return;
        uint32 d = ++members[sp].directs;
        for (uint256 s = 1; s <= 4; ++s) {
            if (d == _stageNeed(s)) {
                _stageList[s].push(sp);
                salary[s][sp] = Salary(uint32(_weekOf(block.timestamp)), 0, false);
                ++stageActive[s];
            }
        }
        _bumpWeekDirects(sp);
    }

    function _stageNeed(uint256 s) private pure returns (uint256) {
        return s == 1 ? 10 : s == 2 ? 30 : s == 3 ? 60 : 100;
    }

    /// New direct of `sp` this week; keep the week's top 3 (more directs first,
    /// equal count: who reached it first stays ahead).
    function _bumpWeekDirects(address sp) private {
        uint256 w = _weekOf(block.timestamp);
        uint32 c = ++weekDirects[w][sp];
        address[3] storage t = _top[w];
        uint256 i = 3;
        for (uint256 k; k < 3; ++k) {
            if (t[k] == sp) {
                i = k;
                break;
            }
        }
        if (i == 3) {
            if (t[2] != address(0) && c <= weekDirects[w][t[2]]) return;
            t[2] = sp;
            i = 2;
        }
        while (i > 0 && c > weekDirects[w][t[i - 1]]) {
            (t[i - 1], t[i]) = (t[i], t[i - 1]);
            --i;
        }
    }

    // ================================================================== internals: IDs

    /// New ID: first empty spot (breadth first) of the sponsor's tree, or a new
    /// tree when `rebirth` or when no upline holds this slot.
    function _createId(address owner, uint256 slot, uint256 value, bool rebirth) private {
        uint32 top = rebirth ? 0 : _findTop(owner, slot);
        uint32 prev = activeNode[owner][slot];
        uint16 cycle = prev == 0 ? 1 : _nodes[prev].cycle + 1;
        uint32 id = uint32(_nodes.length);
        uint32 parent;
        uint32 index;
        if (top == 0) {
            top = id; // starts its own tree
        } else {
            index = uint32(_tree[top].length);
            parent = _tree[top][(index - 1) / 2];
        }
        _tree[top].push(id);
        _nodes.push(Node(owner, top, parent, index, uint8(slot), 0, 0, cycle, 0));
        activeNode[owner][slot] = id;
        emit IdCreated(id, owner, uint8(slot), cycle, top, parent, index, value);

        // business + pool reserve
        weekBusiness[_weekOf(block.timestamp)] += value;
        dayBusiness[block.timestamp / 1 days] += value;
        uint256 used = (value * POOL_RESERVE_BPS) / BPS;
        reservedOpen += used;

        // 40% direct -> original sponsor
        address sp = members[owner].sponsor;
        uint256 direct = (value * DIRECT_BPS) / BPS;
        _pay(sp == address(0) ? company : sp, direct, KIND_DIRECT, 0, id);
        used += direct;

        if (parent != 0) used += _levels(id, value);
        _companyAcc += value - used;
    }

    /// Top of the tree holding the sponsor's active ID of this slot, else the
    /// nearest upline's. 0 = nobody up the sponsor chain holds this slot.
    function _findTop(address owner, uint256 slot) private view returns (uint32) {
        address cand = members[owner].sponsor;
        for (uint256 i; i < MAX_UPLINE_SEARCH && cand != address(0); ++i) {
            uint32 a = activeNode[cand][slot];
            if (a != 0) return _nodes[a].top;
            cand = members[cand].sponsor;
        }
        return 0;
    }

    /// Level 1..4 to the 4 IDs above in the tree (parent first). Counts the new
    /// spot for each of them; Level-4 spots 12..16 go to the rebirth fund; the
    /// 30th spot queues the rebirth. Returns the amount used.
    function _levels(uint32 id, uint256 value) private returns (uint256 used) {
        uint32 cur = id;
        for (uint256 k = 1; k <= 4; ++k) {
            uint32 up = _nodes[cur].parent;
            if (up == 0) break; // no more uplines -> company
            Node storage a = _nodes[up];
            uint256 amount = (value * (125 << k)) / BPS; // 2.5% 5% 10% 20%
            ++a.filled;
            bool fund;
            if (k == 4) fund = ++a.l4 >= REBIRTH_FROM_L4;
            if (fund) {
                a.fund += uint128(amount);
                totalFunds += amount;
                emit RebirthFunded(up, id, amount);
            } else {
                _pay(a.owner, amount, KIND_LEVEL, uint8(k), id);
            }
            used += amount;
            if (a.filled == TREE_PLACES && a.fund >= value) _rebirthQueue.push(up);
            cur = up;
        }
    }

    // ================================================================== internals: periods

    function _weekOf(uint256 ts) private pure returns (uint256) {
        return (ts - 4 days) / 1 weeks; // weeks start Monday 00:00 UTC
    }

    function _closePeriods() private {
        uint256 today = block.timestamp / 1 days;
        for (uint256 d = lastClosedDay + 1; d < today; ++d) _closeDay(d);
        if (lastClosedDay < today - 1) lastClosedDay = today - 1;

        uint256 week = _weekOf(block.timestamp);
        for (uint256 w = lastClosedWeek + 1; w < week; ++w) _closeWeek(w);
        if (lastClosedWeek < week - 1) lastClosedWeek = week - 1;
    }

    function _closeDay(uint256 d) private {
        uint256 b = dayBusiness[d];
        if (b == 0) return;
        emit PeriodClosed(false, d, b);
        uint256 pool = (b * ONE_STROKE_BPS) / BPS;
        reservedOpen -= pool;
        _queue(KIND_ONE_STROKE, 0, d, pool, strokeActive, _strokeList.length);
    }

    function _closeWeek(uint256 w) private {
        uint256 b = weekBusiness[w];
        if (b == 0) return;
        emit PeriodClosed(true, w, b);
        reservedOpen -= (b * WEEK_POOL_BPS) / BPS;

        // Weekly Salary: 4 stages, 1% each, equal split (queued)
        for (uint256 s = 1; s <= 4; ++s) {
            _queue(KIND_SALARY, s, w, (b * SALARY_BPS) / BPS, stageActive[s], _stageList[s].length);
        }

        // Weekly Reward: top 3 by new directs of the week, min 2
        address[3] memory t = _top[w];
        for (uint256 i; i < 3; ++i) {
            uint256 amount = (b * (i == 0 ? 100 : i == 1 ? 60 : 40)) / BPS;
            if (t[i] != address(0) && weekDirects[w][t[i]] >= MIN_REWARD_DIRECTS) {
                _pay(t[i], amount, KIND_REWARD, uint8(i + 1), uint32(w));
            } else {
                _companyAcc += amount;
            }
        }

        // Weekly Lottery: 1 winner among Slot 1 + 2 holders
        uint256 lot = (b * LOTTERY_BPS) / BPS;
        uint256 n = lotteryEntrants.length;
        if (n == 0) {
            _companyAcc += lot;
        } else {
            uint256 r = uint256(keccak256(abi.encode(blockhash(block.number - 1), block.timestamp, w, n)));
            _pay(lotteryEntrants[r % n], lot, KIND_LOTTERY, 1, uint32(w));
        }
    }

    function _queue(uint8 kind, uint256 stage, uint256 period, uint256 pool, uint256 count, uint256 end) private {
        if (pool == 0) return;
        if (count == 0) {
            _companyAcc += pool;
            return;
        }
        uint256 share = pool / count;
        uint256 total = share * count;
        _companyAcc += pool - total; // rounding dust
        if (total == 0) return;
        queued += total;
        _jobs.push(Job(kind, uint8(stage), uint32(period), 0, uint32(end), uint128(share), uint128(total)));
    }

    // ================================================================== internals: queue

    function _work(uint256 maxRebirths, uint256 steps) private {
        for (uint256 r; r < maxRebirths && rebirthHead < _rebirthQueue.length; ++r) {
            Node storage n = _nodes[_rebirthQueue[rebirthHead++]];
            uint256 value = price(n.slot);
            n.fund -= uint128(value);
            totalFunds -= value;
            _createId(n.owner, n.slot, value, true); // rebirth ID starts a new empty tree
        }

        while (steps > 0 && jobHead < _jobs.length) {
            Job storage j = _jobs[jobHead];
            bool isSalary = j.kind == KIND_SALARY;
            address[] storage list = isSalary ? _stageList[j.stage] : _strokeList;
            while (steps > 0 && j.cursor < j.end) {
                address a = list[j.cursor++];
                --steps;
                uint256 amount = isSalary ? _salaryDue(j, a) : _strokeDue(j, a);
                if (amount > 0) {
                    j.left -= uint128(amount);
                    queued -= amount;
                    _pay(a, amount, j.kind, j.stage, j.period);
                }
            }
            if (j.cursor < j.end) break;
            // finished: what is left (members who left the pool meanwhile, caps) -> company
            queued -= j.left;
            _companyAcc += j.left;
            j.left = 0;
            ++jobHead;
        }
    }

    function _salaryDue(Job storage j, address a) private returns (uint256) {
        Salary storage s = salary[j.stage][a];
        if (s.done || s.reachedWeek > j.period || j.left < j.share) return 0;
        if (++s.paid >= SALARY_MAX_WEEKS) {
            s.done = true;
            --stageActive[j.stage];
        }
        return j.share;
    }

    function _strokeDue(Job storage j, address a) private returns (uint256 amount) {
        Stroke storage s = oneStroke[a];
        if (!s.active || s.day > j.period) return 0;
        uint256 cap = 2 * 1200 * unit; // 2x the $1,200 bundle, gross
        amount = j.share;
        if (amount > j.left) amount = j.left;
        if (s.earned + amount >= cap) {
            amount = cap - s.earned;
            s.active = false;
            --strokeActive;
        }
        s.earned += uint128(amount);
    }

    // ================================================================== internals: money

    /// Member payout: 5% fee -> company, 95% -> member. Company: no fee.
    function _pay(address to, uint256 gross, uint8 kind, uint8 level, uint32 ref) private {
        if (gross == 0) return;
        if (to == company) {
            _companyAcc += gross;
            emit Payout(to, kind, level, ref, gross, gross);
            return;
        }
        uint256 fee = (gross * PAYOUT_FEE_BPS) / BPS;
        _companyAcc += fee;
        emit Payout(to, kind, level, ref, gross, gross - fee);
        _send(to, gross - fee);
    }

    function _flushCompany() private {
        uint256 amount = _companyAcc;
        if (amount == 0) return;
        _companyAcc = 0;
        _send(company, amount);
    }

    /// USDT transfer that accepts tokens returning no value. Never reverts:
    /// a failed transfer is kept in unpaid[to] for payUnpaid().
    function _send(address to, uint256 amount) private {
        (bool ok, bytes memory data) = usdt.call(abi.encodeWithSelector(0xa9059cbb, to, amount));
        if (ok && (data.length == 0 || (data.length >= 32 && abi.decode(data, (bool))))) return;
        unpaid[to] += amount;
        totalUnpaid += amount;
        emit TransferFailed(to, amount);
    }

    function _pull(uint256 amount) private {
        (bool ok, bytes memory data) =
            usdt.call(abi.encodeWithSelector(0x23b872dd, msg.sender, address(this), amount));
        if (!ok || (data.length != 0 && (data.length < 32 || !abi.decode(data, (bool))))) revert PaymentFailed();
    }
}
