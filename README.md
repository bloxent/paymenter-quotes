# Quotes for Paymenter

Write a price, and the customer accepts it with one press. With contracts that have a term and a notice, servers that are paid by the hour, and services that change hands with everything in them. Part of Bloxent, by Zrzur.

<!-- cover -->
![Quotes for Paymenter: write a price, get a yes](art/cover.png)
<!-- /cover -->

## Quotes

- **From your own products**, with their plans and choices, next to the price in the shop. Add your own lines, like moving a world, once or every month.
- **One page to read, ask and accept.** The customer opens the link, leaves out what you marked as optional, asks a question, writes the name and accepts. Order, bill and services come out of it at your price, and the price stays when the bill comes again.
- **For people without an account too.** Anybody with the link can read it. Accepting asks for an account with the address the quote was written to.
- **Customers can ask for one**, in their account or with everything that lies in the cart.
- **What was accepted stays.** Name, day and every line are kept as they were. When somebody changes the quote in the last second, the customer reads it again first.
- **A PDF** in your colour and with your numbers, also in Arabic.
- You see when it was opened, how many say yes, and a letter reminds the customer before it ends.

## Contracts

- **A term, a notice, and what comes after it**: it goes on and can be ended at any time, it begins again, or it ends.
- **Everybody who orders a product, or only those who want to pay less.** "Stay 12 months and pay 10 % less" stands beside the service, and the customer decides.
- **Ending it is one press** on a page that says the last day before anybody presses. No letter to write, nobody to call. Until then a change of mind is one press as well.
- When a contract would begin again, a letter comes in time, so nobody stays by accident.
- You can end a contract for somebody, or let them go at once.

## By the hour

- **A server for one evening.** You say which products, and the price by the hour comes from the price by the month. With your surcharge, or with a price of your own.
- **Never more than a month costs**, if you want it so. Switched off it costs only the part that you choose.
- **Taken from the credit once a day**, with one bill for the month. Nothing is ever owed: without credit the server stops, waits as many days as you say, and says so by letter.
- The page of the server says what it costs now, how long the credit lasts, and has the switch.
- **To the month with one press**, and the server stays where it is.

## Handed over

- **Give a server to a friend**, with its files, its paid days and its contract. A letter goes out, the other one says yes, and it is theirs. In the panel as well.
- Not in the first days, not with an open bill, and never without the yes of both. Your team can do it by hand.

Everything is in English, Arabic, German, French, Spanish, Russian and Chinese.

<!-- pictures -->
## In pictures

### Read, ask, accept

One page with everything: what it costs first and later, what can be left out, the contract, and the talk about it.

![The page of a quote with its lines and the button to accept it](art/quote.webp)

### Every quote and where it stands

Asked for, sent, opened, accepted. And how many of a hundred say yes.

![The list of quotes with their states](art/quotes.webp)

### Written from your own products

Plans and choices come from the shop, and the normal price stands below yours.

![The form in which a quote is written](art/write.webp)

### Contracts with a term and a notice

For everybody who orders, or as an offer: stay longer and pay less.

![The contracts and the services they belong to](art/contracts.webp)

### Ended with one press

The last day is there before anybody presses, and there is nobody to call.

![The page of a contract with the button to end it](art/contract.webp)

### Which products go by the hour

The price comes from the price by the month, and is never more than a month costs.

![Products with a price by the hour, and the servers that run that way](art/rates.webp)

### A clock and a switch

What it costs now, how long the credit lasts, and what every month was.

![The page of a server that is paid by the hour](art/clock.webp)

### Give a server to a friend

With its files, its paid days and its contract. It moves when the other one says yes.

![The page on which a service is given to somebody else](art/give.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install quotes` on the command line. By hand:
<!-- /way -->

1. Put the folder `BloxentQuotes` into `extensions/Others` of your Paymenter.
2. Admin area, **Extensions**, install **Quotes**. Colour, numbers and the foot of the PDF are in its settings.
3. **Quotes** in the menu, **Write a quote**. Contracts and prices by the hour do nothing until you add one there.

By the hour needs credit to be turned on in Paymenter, and its scheduler, which runs in every normal installation.

The four rights of a role: see it, write quotes, change contracts and prices by the hour, and give services to somebody else.

## Good to know

- How long consumers may be bound, and with what notice, is a question of the law where you and they live. Ask somebody who knows it. The page to end a contract is there for everybody, with or without such a law.
- Services that run already are bound to nothing, also when you make a contract for their product.
- Paymenter ends services whose bill is not paid. That stays so inside a contract. What is then owed is between you and the customer.
- When you take the extension out, servers by the hour go on by the month, so that nobody loses one.

## Tried, and not tried

Tried in Paymenter 1.6.3 with 218 checks, 29 more in a real Chrome, also in Arabic and on a phone, and 16 with a real Pterodactyl 2 panel, once with the server extension of Paymenter and once with [Bridge](https://github.com/bloxent/paymenter-bridge): a server by the hour was made, switched off and on, moved to the month, given to another person who then owned it in the panel, and deleted when the credit was gone.

Not tried: a payment with real money, a real mail server, and a clock that ran for a whole month. The months in our checks were jumped over. With other server extensions switching off means what they do when a service is suspended.

## Tests

`tests/run.sh <container>` runs them in a local Paymenter in Docker, `tests/live.sh <shop> <panel> <egg> <node>` with a panel of its own beside it. Never on a shop with customers.

Bloxent by Zrzur. See `LICENSE`.
