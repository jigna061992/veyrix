// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

/**
 * @title VeyrixCore — fully on-chain VEYRIX slot platform (BSC Testnet, Mock USDT).
 *
 * No owner, no admin, no pause, no upgrade, no claim. Every income is pushed to
 * the member's wallet automatically. The only special address is `company`
 * (member id 1, root of every sponsor chain), which only RECEIVES money.
 *
 * Rules (Veyrix_Project_Report.pdf + client decisions, 2026-12-19):
 *  - 15 slots, bought in order (Slot N after N-1), each once. Slot 16 = Open-End, not sold.
 *  - Every member has ONE ID per slot and an OWN tree under it: 30 places
 *    (L1 1-2, L2 3-6, L3 7-14, L4 15-30), filled left to right, level by level.
 *  - A new ID goes into the sponsor's tree (next free place). If the sponsor has
 *    no ID of that slot, into the tree of the nearest upline that has one
 *    ("spillover"). No such upline -> the ID sits in no tree.
 *  - Every purchase, value V:
 *      40%   direct -> ALWAYS the buyer's original sponsor, also when the ID spilled
 *            into an upline's tree (company only if the buyer has no sponsor).
 *      2.5 / 5 / 10 / 20% -> ONLY the tree owner, the % of the level the place
 *            is on (L1 2.5%, L2 5%, L3 10%, L4 20%), direct or spillover.
 *            Members on the places above earn nothing from it, and nobody
 *            earns from the trees of their directs: the other levels -> company.
 *      9.5%  reserved for pools (Salary 4 x 1%, Reward 2%, Lottery 1% weekly;
 *            One Stroke 2.5% daily)
 *      rest  -> company
 *  - Rebirth: the tree owner's 20% from places 26..30 (Level-4 places 12..16)
 *    is held as a rebirth fund (= 1 slot). When the 30th place fills, the SAME
 *    ID is re-activated: its tree empties and fills again from Level 1 (next
 *    round, cycle + 1), and the rebirth is placed like a purchase in the sponsor's
 *    tree (else the nearest upline's) at the next free place. The fund (value V)
 *    pays it: 40% to the owner's original sponsor, the level % of that place to the
 *    owner of the tree it sits in, 9.5% pools, rest company. Unlimited.
 *  - Weekly business = value of all purchases + rebirths, Monday 00:00 UTC ..
 *    Sunday. Day = 00:00 UTC.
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
    uint256 public constant REBIRTH_FROM_PLACE = 26; // Level-4 place 12 of 16
    uint256 public constant SALARY_MAX_WEEKS = 16;
    uint256 public constant MIN_REWARD_DIRECTS = 2;
    uint256 public constant ONE_STROKE_SLOTS = 7;
    uint256 public constant MAX_UPLINE_SEARCH = 256; // sponsor-chain steps when looking for a tree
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
        uint32 tree; // ID whose tree this ID sits in (0 = none)
        uint16 treeCycle; // round of that tree it sits in
        uint8 slot;
        uint8 place; // 1..30 in that tree
        uint8 filled; // places filled in this ID's own tree, current round
        uint16 cycle; // round of this ID's own tree: 1, then +1 per rebirth
        uint128 fund; // rebirth fund held
    }

    Node[] private _nodes; // index 0 unused
    mapping(address => mapping(uint256 => uint32)) public activeNode; // member => slot => its ID
    mapping(uint32 => mapping(uint16 => uint32[31])) private _places; // ID => round => place => ID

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

    uint256 private _lock = 1;

    // ------------------------------------------------------------------ events
    event Registered(address indexed member, address indexed sponsor, uint32 id);
    event IdCreated(
        uint32 indexed id, address indexed owner, uint8 slot, uint32 tree, uint16 treeCycle, uint8 place, bool direct, uint256 value
    );
    /// The same ID re-activated by its rebirth fund; its own tree starts round `cycle`.
    /// It is also placed like a purchase: `tree`/`treeCycle`/`place` = where it sits in the
    /// sponsor's (or an upline's) tree (tree 0 = none), `direct` = it sits in its sponsor's own tree.
    event Reborn(
        uint32 indexed id,
        address indexed owner,
        uint8 slot,
        uint16 cycle,
        uint256 value,
        uint32 tree,
        uint16 treeCycle,
        uint8 place,
        bool direct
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
        _createId(msg.sender, slot, value);
        _work(QUEUE_STEPS_PER_TX);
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
            _createId(msg.sender, s, price(s));
        }
        _strokeList.push(msg.sender);
        oneStroke[msg.sender] = Stroke(0, uint32(block.timestamp / 1 days), true);
        ++strokeActive;
        emit OneStrokeJoined(msg.sender);
        _work(QUEUE_STEPS_PER_TX / 2);
        _flushCompany();
    }

    /// Anyone: close finished days/weeks, pay queued pool payouts.
    function run(uint256 maxSteps) external nonReentrant {
        _closePeriods();
        _work(maxSteps);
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

    /// The 30 places of an ID's own tree in round `cycle` (0 = empty), index 0 = place 1.
    function treeOf(uint32 id, uint16 cycle) external view returns (uint32[30] memory out) {
        for (uint256 p = 1; p <= TREE_PLACES; ++p) out[p - 1] = _places[id][cycle][p];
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
        return (_jobs.length - jobHead, 0); // rebirths happen at once (no queue)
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

    /// A purchase: one new ID, placed in the sponsor's tree (or an upline's).
    function _createId(address owner, uint256 slot, uint256 value) private {
        uint32 tree = _findTree(owner, slot);
        address sp = members[owner].sponsor;
        bool direct = tree != 0 && _nodes[tree].owner == sp; // sits in its own sponsor's tree
        uint16 treeCycle;
        uint256 place;
        if (tree != 0) {
            treeCycle = _nodes[tree].cycle;
            place = uint256(_nodes[tree].filled) + 1; // never > 30: a full tree is reborn at once
        }
        uint32 id = uint32(_nodes.length);
        _nodes.push(Node(owner, tree, treeCycle, uint8(slot), uint8(place), 0, 1, 0));
        activeNode[owner][slot] = id;
        emit IdCreated(id, owner, uint8(slot), tree, treeCycle, uint8(place), direct, value);

        uint256 used = _business(value);
        if (sp != address(0)) {
            // 40% always goes to the ORIGINAL sponsor, also when the ID spilled into an
            // upline's tree (the tree owner then earns only the level % below).
            uint256 d = (value * DIRECT_BPS) / BPS;
            _pay(sp, d, KIND_DIRECT, 0, id);
            used += d;
        } // no sponsor (the company's own ID): the 40% stays with the company

        if (tree != 0) {
            _places[tree][treeCycle][place] = id;
            _nodes[tree].filled = uint8(place);
            used += _levels(id, tree, place, value);
        }
        _companyAcc += value - used;
        if (place == TREE_PLACES) _rebirth(tree);
    }

    /// Week/day business + the 9.5% pool reserve. Returns the reserve.
    function _business(uint256 value) private returns (uint256 reserve) {
        weekBusiness[_weekOf(block.timestamp)] += value;
        dayBusiness[block.timestamp / 1 days] += value;
        reserve = (value * POOL_RESERVE_BPS) / BPS;
        reservedOpen += reserve;
    }

    /// The sponsor's ID of this slot, else the nearest upline's. 0 = none.
    function _findTree(address owner, uint256 slot) private view returns (uint32) {
        address cand = members[owner].sponsor;
        for (uint256 i; i < MAX_UPLINE_SEARCH && cand != address(0); ++i) {
            uint32 t = activeNode[cand][slot];
            if (t != 0) return t;
            cand = members[cand].sponsor;
        }
        return 0;
    }

    /// Only the tree owner earns: the % of the level the place is on (L1 2.5%,
    /// L2 5%, L3 10%, L4 20%). Places 26..30: that 20% -> the rebirth fund.
    function _levels(uint32 id, uint32 tree, uint256 place, uint256 value) private returns (uint256 used) {
        uint256 k = place < 3 ? 1 : place < 7 ? 2 : place < 15 ? 3 : 4;
        used = (value * (125 << k)) / BPS; // 2.5% 5% 10% 20%
        if (place >= REBIRTH_FROM_PLACE) {
            _nodes[tree].fund += uint128(used);
            totalFunds += used;
            emit RebirthFunded(tree, id, used);
        } else {
            _pay(_nodes[tree].owner, used, KIND_LEVEL, uint8(k), id);
        }
    }

    /// 30/30: the same ID starts its next round (its own tree empties and fills again
    /// from place 1) AND the rebirth is placed like a purchase: into the sponsor's
    /// tree (else the nearest upline's) at the next free place. The fund (1 slot) pays it:
    ///   40%      -> the original sponsor (always, also on spillover; company if none)
    ///   level %  -> ONLY the owner of the tree it is placed in (places 26..30: that
    ///               owner's rebirth fund), the other levels -> company
    ///   9.5%     -> pools, rest -> company
    /// A host tree that this rebirth fills to 30/30 is reborn too (always an upline: ends).
    function _rebirth(uint32 id) private {
        Node storage n = _nodes[id];
        uint256 value = price(n.slot);
        n.fund -= uint128(value);
        totalFunds -= value;
        n.filled = 0;
        ++n.cycle;

        uint32 host = _findTree(n.owner, n.slot);
        address sp = members[n.owner].sponsor;
        uint16 hostCycle;
        uint256 place;
        if (host != 0) {
            hostCycle = _nodes[host].cycle;
            place = uint256(_nodes[host].filled) + 1; // never > 30: a full tree is reborn at once
        }
        emit Reborn(
            id, n.owner, n.slot, n.cycle, value, host, hostCycle, uint8(place), host != 0 && _nodes[host].owner == sp
        );

        uint256 used = _business(value);
        uint256 d = (value * DIRECT_BPS) / BPS;
        _pay(sp == address(0) ? company : sp, d, KIND_DIRECT, 1, id); // level 1 = direct from a rebirth
        used += d;
        if (host != 0) {
            _places[host][hostCycle][place] = id;
            _nodes[host].filled = uint8(place);
            used += _levels(id, host, place, value);
        }
        _companyAcc += value - used;
        if (place == TREE_PLACES) _rebirth(host);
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

    function _work(uint256 steps) private {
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
