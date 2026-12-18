// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

/**
 * @title MockUSDT — LOCAL TESTING ONLY (in-process Hardhat network).
 * On BSC Testnet the already deployed Mock USDT is used instead.
 *
 * 18 decimals like BEP20 USDT, open faucet (max 10,000 per call, like the
 * testnet one) and two test switches used by scripts/sim/06-unpaid-retry.js:
 *  - setBlocked(addr, true): transfers TO addr return false (no revert)
 *  - setNoReturn(true): transfer/transferFrom return no value (USDT-mainnet style)
 */
contract MockUSDT {
    string public constant name = "Mock USDT";
    string public constant symbol = "USDT";
    uint8 public immutable decimals;
    uint256 public totalSupply;

    mapping(address => uint256) public balanceOf;
    mapping(address => mapping(address => uint256)) public allowance;
    mapping(address => bool) public blocked;
    bool public noReturn;

    event Transfer(address indexed from, address indexed to, uint256 value);
    event Approval(address indexed owner, address indexed spender, uint256 value);

    constructor(uint8 decimals_) {
        decimals = decimals_;
    }

    function faucet(uint256 amount) external {
        require(amount <= 10_000 * 10 ** decimals, "MockUSDT: max 10000");
        _mint(msg.sender, amount);
    }

    function mint(address to, uint256 amount) external {
        _mint(to, amount);
    }

    function setBlocked(address who, bool on) external {
        blocked[who] = on;
    }

    function setNoReturn(bool on) external {
        noReturn = on;
    }

    function approve(address spender, uint256 amount) external returns (bool) {
        allowance[msg.sender][spender] = amount;
        emit Approval(msg.sender, spender, amount);
        return true;
    }

    function transfer(address to, uint256 amount) external returns (bool) {
        if (blocked[to]) return false;
        _move(msg.sender, to, amount);
        _ret();
        return true;
    }

    function transferFrom(address from, address to, uint256 amount) external returns (bool) {
        if (blocked[to]) return false;
        uint256 a = allowance[from][msg.sender];
        require(a >= amount, "MockUSDT: allowance");
        if (a != type(uint256).max) allowance[from][msg.sender] = a - amount;
        _move(from, to, amount);
        _ret();
        return true;
    }

    function _move(address from, address to, uint256 amount) private {
        require(balanceOf[from] >= amount, "MockUSDT: balance");
        balanceOf[from] -= amount;
        balanceOf[to] += amount;
        emit Transfer(from, to, amount);
    }

    function _mint(address to, uint256 amount) private {
        totalSupply += amount;
        balanceOf[to] += amount;
        emit Transfer(address(0), to, amount);
    }

    /// USDT-mainnet style: return no data at all.
    function _ret() private view {
        if (noReturn) {
            assembly {
                return(0, 0)
            }
        }
    }
}
