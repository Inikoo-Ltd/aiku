---
title: Recording staff time on fulfilment work
summary: The fulfilment Labour page — a supervisor puts warehouse staff on a fulfilment job from their own screen, with the activity and the customer, and stops it when they move on. The dashboard shows who is on fulfilment work now and how many hours it took per person, activity and customer, and a finished job can be charged to the customer's open bill.
date: 2026-12-15
tags: fulfilment, warehouse, labour, clocking, billing
category: warehouse
help_routes: grp.org.fulfilments.show.operations.labour
---

<aside class="tldr">
Open <b>your fulfilment → Labour</b> in the sidebar. Press <b>Assign staff</b>, choose the people, the activity and, if you know it, the customer, and the clock starts; press <b>Stop</b> when they go back to other work. The <b>Dashboard</b> tab shows who is on fulfilment work right now and the hours it took today, yesterday, in 7 or 30 days, split by person, activity and customer. The <b>Work recorded</b> tab lists every job, and is where a finished job is charged to the customer. Nobody needs a tablet: the supervisor records everything from their own screen.
</aside>

## What it is for

Warehouse staff are lent to fulfilment for a few hours at a time: unloading a container, putting pallets away, picking and packing for a customer. Those hours were not written down anywhere, so nobody could say how much of the warehouse's time fulfilment takes. This page records them.

A job here is not a clocking. People keep clocking in and out as always; the job only says which part of that time went to fulfilment.

## Putting people on a job

Press **Assign staff** at the top of the page.

1. **People**: choose one or several. Those clocked in now are listed first; the others show **Not clocked in**.
2. **Activity**: Picking and packing, Goods in, Put-away, Loading and unloading, or Other manual work.
3. **Customer** (optional): who the work is for. Leave it empty for work that is for no customer in particular.
4. **Starting now** or **Already done**:
   - **Starting now** starts the clock at this moment. It runs until you press **Stop**. Somebody already on another fulfilment job is moved to the new one, and the old job ends.
   - **Already done** asks for **From** and **To**, for work you record afterwards. It cannot overlap another job of the same person, or be in the future.
5. **Note** (optional), e.g. "unloading the 40ft container".

Press **Start the clock** or **Record the work**.

## Stopping and correcting

- **Stop** on a person's card, or on their row in **Work recorded**, ends the job now.
- **Edit** changes the activity, the customer, the note and the times. **Delete** is inside the same box and asks for a second press.
- If somebody clocks out and the job is still running two hours later, aiku ends it at their clock-out.
- A job running for 16 hours with no clock-out to go by is ended and marked **Left running: set the end**. It shows in a yellow box on the dashboard until somebody opens it and sets when the work really ended.

## How the hours are counted

- Only time on the clock counts. A job from 9:00 to 14:00 with a lunch break off the clock from 12:00 to 12:30 counts 4h 30m.
- Somebody with no clocking at all during the job counts its whole length.
- A clock-in that was never closed counts until now for 18 hours and is ignored after that. If somebody forgets to clock out, the hours of that day's job go down until the clocking is corrected.
- When a clocking is corrected, the hours of the job follow by themselves.
- A job belongs to the day it started.

## The Dashboard tab

- **On fulfilment work now**: a card per person with the activity, the customer and a running clock.
- **Today**, **Yesterday**, **7 days**, **30 days** switch the period, and the date box beside them takes any range, such as a calendar week or month. Three figures follow it, each beside the period before: **Hours on fulfilment**, **People who worked on it** and **Share of their clocked time**, which is the part of everything those people clocked that went to fulfilment.
- **By person**, **By activity** and **By customer** split the hours. By customer also shows the hours in jobs already charged.
- **Last 30 days** is the hours per day.

## Charging a job to the customer

In **Work recorded**, a finished job that has a customer shows **Charge**.

1. Press **Charge**. The box shows the customer, the person, the activity and the hours worked.
2. Choose the **Service** to charge. Each one shows its price.
3. Type the **Quantity**. Aiku does not fill it in or round it: how many units the work is worth is your decision.
4. Press **Add to the bill**.

The job now shows what was charged, and a line of that service is on the customer's open bill.

- A charged job cannot be edited or deleted. Press **Take the charge off** twice first; the line leaves the bill.
- The charge can only be taken off while the bill is still open. Once the bill is invoiced it stays.
- If the line is deleted from the bill itself, the job goes back to not charged.
- A customer with no open bill cannot be charged this way.
- The quantity charged does not change when a clocking is corrected later, only the hours shown do.

<aside class="wayfinder"><strong>Where to click in aiku</strong>
<ul>
<li><b>Put people on a job:</b> your fulfilment → <b>Labour</b> → <b>Assign staff</b>.</li>
<li><b>From the warehouse:</b> your warehouse → <b>Team</b> → <b>Fulfilment labour</b>.</li>
<li><b>Stop a job:</b> <b>Labour</b> → <b>Stop</b> on the person's card.</li>
<li><b>Record work afterwards:</b> <b>Assign staff</b> → <b>Already done</b>.</li>
<li><b>Charge a job:</b> <b>Labour</b> → <b>Work recorded</b> → <b>Charge</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permissions you need</strong>
<ul>
<li>Seeing the page needs view rights on the fulfilment, or accounting view rights in the organisation.</li>
<li>Assigning staff, stopping and editing is for fulfilment supervisors and the supervisors of the fulfilment's warehouses.</li>
<li>Charging and taking a charge off is for fulfilment supervisors and people who can edit the fulfilment. Warehouse supervisors record the work but do not charge it.</li>
</ul>
</aside>

Related: <a href="/docs/running-the-warehouse-team">Running the warehouse team</a> for who is on site and their clockings, and <a href="/docs/correcting-a-clocking">Correcting a clocking</a> when a clock-out is missing.
