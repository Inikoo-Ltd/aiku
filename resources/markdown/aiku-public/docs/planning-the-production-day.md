---
title: Planning the production day
summary: For the production manager and the floor supervisor - putting jobs on a day's plan without naming anyone, giving each step to an operator, and what happens to work not finished on its day.
date: 2026-12-02
tags: production, planning, floor
category: production
help_routes: grp.org.productions.show.operations.day_plan, grp.org.productions.show.operations.day_plan_proposal, grp.org.productions.show.operations.day_plan_results, grp.org.productions.show.operations.materials_check
series: Ordering from partners
order: 14
---

<aside class="tldr">
Two people, two jobs. The <b>manager</b> decides what is made on a day: on the <b>To produce</b> board she picks the cards and presses <b>Plan for this day</b>, without naming anyone. The <b>supervisor</b> opens <b>Operations → Day plan</b> and gives every step of every planned job to an operator. Each operator then sees their own steps on the floor screen. Anything not finished on its day stays on the plan in amber until someone confirms it for a new day.
</aside>

## The manager plans the day

On **Factory → To produce**, the board works as before: cards go from **Backlog** to **Preparing**, where the quantity is set, and from **Preparing** to **Assigned**, where the job order is created.

When a card is dropped on **Assigned**, the small window that asks *Who makes it?* now starts with a date and a button:

1. Pick the day. It opens on today.
2. Press **Plan for this day**.

A job order is created for that day with nobody named on it. Each card becomes its own job order, so each can be ordered and moved on its own. Several cards selected and dropped together are planned together, one job order each.

Picking a name from the list below still works as it always did: the whole job goes to that person and is not on any day's plan.

A job that already has someone named can be put on a plan too: press the pencil next to the name on its card and then **Plan for this day**. The name is taken off the job and the supervisor gives out its steps.

## The supervisor gives out the steps

**Factory → Operations → Day plan** lists the jobs planned for the day, one row per product on a job.

| Column | Meaning |
| --- | --- |
| Order | the place of the job in the day - type a number to move it |
| Job | the job order and its state |
| Product | what is made |
| Qty | how many |
| Steps and operators | every step of the recipe: made so far / asked for, and who it is given to |
| Planned | the day it was planned for |

Each step has its own list of names. Choose one and that step appears on that person's floor screen, and on nobody else's. A step with an amber border has nobody yet; the bar at the top counts them, *3 steps without an operator*, so nothing is left out by mistake.

Under a step not done yet, **Fastest** shows up to three artisans who are quickest at that step, with their usual pace per hour, about how many hours the rest would take them, and how many sessions the figure comes from. Press a name to give them the step. It is only a guide: nothing is given out until you press, and the same names appear on the job order's page. The pace comes from the last 180 days on the same step of the same product family, and only for artisans with at least 3 sessions. Sessions made when the step's target was very different from today's (more than one and a half times higher or lower) are left out, because the step may have been counted another way then, and products of the family are only compared when their target is the same. If a step has a target, sessions recorded without one are left out too. Sessions shorter than 15 minutes, development work, combined batches and jobs left open after the shift that nobody has corrected are not counted. *Not clocked in today* means the artisan has not clocked in yet; Aiku does not check holidays here. When nobody has enough sessions, nothing is shown. Only the production manager and the floor supervisors see these figures.

**Fastest for the whole job** shows the same kind of list wherever a whole job is given to one artisan: the *Who makes it?* window on **To produce** and **To restock**, changing the artisan of a job on the board, **Create job order**, and **For** on the job order's page. It adds up the hours of every step the job's artisan would take on, so steps limited to certain artisans or already given to someone are not counted, and it only lists artisans with enough sessions on every one of those steps. When nobody has them, nothing is shown: give out the steps one by one instead.

To change who does a step during the day, choose another name. To take a step back from someone, press the small cross in the list. If the person had already started, the work they did stays recorded under their name: the list only decides who sees the step from now on.

The date at the top moves to another day. Tomorrow's plan can be given out today.

## Letting Aiku propose the plan

On the **Day plan**, **Plan the day** opens a page where Aiku proposes who does which steps. It is only a draft: nothing changes for the artisans until the production manager presses **Approve**. Floor supervisors can look at the plan but not change it.

Press **Propose a plan**. Aiku fills each artisan's day with the hours in their shift, up to **Hours to fill per artisan**. It leaves out holidays, approved leave and anyone you mark off. Work that is late or needed by that day comes first, then what is already planned, then the rest by needed-by date, priority and age. A step only goes on the plan when the steps it waits for are finished or come before it. Jobs on hold, trial runs and jobs planned for a later day are left out. A combined batch or shared mix counts once.

The time comes from the artisan's own speed. If they have none, it comes from the step's target, or else from the team's usual speed, and the step is marked *Learning*. Steps with no timer keep their artisan, or stay open to the artisans allowed to do them, and add no hours. A long job shows the part that fits in the day.

A product in development has no target, so Aiku plans its steps only once they have been started. They stay with the artisan who has them, or who worked on them last, and the time left comes from the *Pace so far on this product step*: what was made on that step of the product in the last 180 days, on this job or others, divided by the hours worked. Until one session on it has closed there is no estimate. A step that is longer than its artisan's day says *Too long for one day, it could be shared* and names up to three artisans with free time, with how much each could take. Press **Share** to split the job between them: they make their part through every step left, it reaches the tablets at once, both parts are locked, and the plan is proposed again. Only a draft plan offers it, and only for a step not started yet, on a job that has not been split, carried on or received, and where no earlier step is part way through. When the making is finished, the new part starts at packing: the pieces already made count for it.

At the side is what was left out and why: materials short, no time estimate, in development, no time left, no artisan, or waiting for an earlier step. Choose a name in **Give to…** to add a step anyway. *Materials not checked* means the recipe lists none. Aiku only warns of a late job when it has a needed-by date.

Drag a step by its handle to another artisan or place, set its hours with the pencil, or take it off with the cross. A moved step is locked, so **Propose again** keeps it where you put it. Press the padlock to unlock it.

From 5 sessions, recent ones count more towards an artisan's speed, here and in the **Fastest** lists: a session counts half as much for every 30 days of age. With 3 or 4 sessions they all count the same. From 5 sessions you also see the usual range, for example *usually 60–75*: about half of their work falls in it, and a narrow range means a steady pace. The range is only for information. Aiku does not use it to choose.

To stop Aiku choosing an artisan for a product, press the crossed circle on their step and then **Don't suggest**. It applies to the Fastest lists and to new plans. A draft is proposed again straight away; an approved plan does not change. Work already started stays with them, and you can still give them the work yourself, with a warning. It does not block them, so a step open to its named artisans still shows on their tablet. It also does not change who aiku gives a new job to when you choose nobody. The product's own maker cannot be excluded. **Products not suggested for an artisan**, at the top, shows who was excluded, by whom and when. **Suggest again** undoes it. Only the production manager can do this.

If your account can see artisan earnings (production managers with accounting access, and accounting), each artisan also shows an estimate, in factories that pay by speed bands. Floor supervisors do not see it. **Speed bonus** is what the bands their own usual speeds reach would add on the planned hours, and the range comes from their usual low and high speeds. **Day** adds that bonus and any Guru bonus to the shift's paid hours at the basic rate. It is a guide, not pay: a speed close to a band's limit can change the band, and the real hours decide. A step with no speed of their own, no timer or no target, with hours you typed, in development, or shared with other jobs counts as *not estimated*. With fewer than 5 sessions there is no range. Hourly artisans have no speed bonus. Overtime, leave pay and payroll changes are left out. When some steps are not estimated, the day says *part estimated* and shows how many of the planned hours the bonus covers, so do not compare it with another artisan's day. Earnings are hidden once the day's first shift starts. Nothing is saved, and nothing changes in payroll.

When you approve, Aiku checks every step again and shows why any could not be applied. Work somebody is doing now stays with them. Approving a later day's plan gives out its steps straight away. After that, every move reaches the tablets at once and is kept in the history. A step taken off goes back to nobody, unless the whole job has an artisan: they still have it. **Look for new work** adds steps raised since: those with no timer join the plan, and the others wait at the side for you to give out.

**Tablets only show work from approved plans** is off until the production manager turns it on. When it is on, artisans only see and can only start steps from approved plans, plus started steps and trial runs. **New customer orders to fill do not appear until you press Look for new work.** Production managers and floor supervisors still see everything.

## Did the day go to plan?

When you approve a plan, Aiku keeps a copy that never changes. From the plan's day on, **Planned vs actual** on **Plan the day** compares it with the work recorded that day; today shows *So far today*. Production managers and floor supervisors can see it. It shows hours and quantities, never pay. Plans approved before this was added have no copy to compare.

Open an artisan to see each piece of work: done, done with others, done before the day, partly done, not started or not given out. A step that was partly done or not started that day says *now finished* if it has been finished or closed short since. If it was moved, taken off or deleted after approval, it says so. Their other work is listed too: added later, not on the plan, done before the plan was approved, or not on a job, such as cleaning. An artisan's lines add up to their total, give or take rounding. Work on several jobs at once is split between them, so its time is never counted twice. Work open to several artisans is grouped at the bottom, and whoever did it also has it in their list.

**Planned for what was made** is the planned time for the quantity actually made, so half the work in half the time counts as on plan. At the top, the planned times are grouped by where they came from (own speed, target, team or typed by hand), so you can see which are realistic. Work with no timer has no hours. A job left running after the shift has its quantity but no hours until somebody checks its times on **Performance**. Later corrections show here too. Aiku already learns speeds from these same sessions, so there is nothing to send back.

## Following the day

The same page shows how the day is going, and refreshes on its own:

- the bar at the top: how many jobs, *12 of 18 steps done*, steps without an operator, jobs not finished on their day;
- beside each step: a grey circle (not started), an amber spinner (started) or a green tick (done), with the count made so far;
- *working now* and the name, when someone has the step open on the floor.

People who can see the page but do not run the floor see the names, not the lists.

## When the supervisor is away

The manager opens the same page and gives out the steps herself. Planning and giving out steps need the same position.

## What was not finished

A planned job with steps still open after its day is not dropped. From the next day on it shows on the Day plan with its old date in amber, and the bar counts it as *not finished on its day*. For each one, choose:

- **Confirm for** the day you are looking at - the job moves to that day's plan, at the end of the order;
- **Take off the plan** - the job stays as a job order but is on no day's plan.

Until one of the two is pressed, the job stays in front of you every day. Its steps also stay on the floor screens of the operators they were given to, so someone who paused a mix yesterday can carry on this morning.

When an operator closes a job short and moves the rest to a new job (see [Working the floor screen](/docs/working-the-floor-screen)), the new job keeps the planned day, the place in the order and the operator of each step.

## When a product is made from another product

Some products are made from another product of the factory: a Puckator jumbo bath bomb (PuckJBB-04) is a JBB-04 bath bomb from stock, shrink-wrapped and labelled. When there are not enough JBB-04 in stock for it, the card on the **To produce** board and its job on the **Day plan** say so in amber, for example *Needs 3 SKO JBB-04, not in stock: make JBB-04 first*. Jobs already on the plan take the stock first, then the backlog cards, oldest first.

Press **Create JBB-04 job** next to the message: the **Create job order** window opens with JBB-04 and the missing SKOs already filled in, and a note saying which product it is for. Check it, choose the artisan and save. Once a JBB-04 job is made for stock, the message turns blue, *Waits for 3 SKO JBB-04 from* the new job, until the bath bombs are made. A JBB-04 job made for a customer or partner order does not count, because those bath bombs are already promised.

The message goes once the step that uses JBB-04 is done.

## Repacking stock, or making only some steps

Sometimes a product is made from stock you already have, without its whole recipe: unlabelled gem bracelet bath bombs packed in 8 (GBBBUL-04) repacked as GBBB-04 in boxes of 4 only need **Packing**. Do not change the recipe for this; it would change every open GBBB-04 job too.

In **Create job order**, add GBBB-04 and press **Repack from stock / only some steps** under the line:

- **Steps in this job**: untick the steps the job skips, here **Mixing** and **Making**. The last step of the recipe always stays, because it is what puts the product in stock. The steps left out never reach the floor screens and are not needed to finish the job.
- **Take the pieces from**: choose GBBBUL-04. When the job is received, one GBBBUL-04 bath bomb leaves stock for every GBBB-04 bath bomb made (one GBBBUL-04 pack of 8 makes two boxes of 4), together with the materials of the steps the job runs, such as the Packing box. The materials of the skipped steps stay in stock.

Stock can also be one part of a gift set. If the XBB-03 stars are already in stock but the snowflakes are made on the job, untick only the star's **Mixing**, **Making** and **Shrinking**, choose the star's SKO in **Take the pieces from**, and set **Pieces of it for each piece made** to 2, because each set has 2 stars. The snowflake steps and **Packing** run as usual. The star needs its own SKO and artefact, and the recipe needs a labelled step for each part. Set this when the job is created; it cannot be added to a job afterwards.

Every part of a set can come from stock too. To pack XBB-02 from bombs already in stock, keep only **Packing**, choose XBB-Tree in **Take the pieces from** and type 2 in the box beside it, then click **Another part from stock**, choose XBB-Star and type 2. When the job is received, 2 XBB-Tree and 2 XBB-Star leave stock for each set made, together with the Packing materials.

A repack job is raised for exactly the SKOs you ask for, never rounded up to a mix batch. Targets and pay for its steps work as for any other job. The recipe and the other jobs of the product do not change.

## Asking the warehouse for materials

Whenever the factory needs something from the warehouse, anyone working in production asks for it at the top of **Factory → Operations → Materials check**, under **Ask the warehouse**. Each line is:

| Field | What to put |
| --- | --- |
| SKO | type the code or the name; the list shows how many SKOs the warehouse and the factory hold |
| Quantity and unit | how you would say it to the warehouse: *3 Boxes*, *1 Pallet*, *80 Bags*, *2 SKOs*, or *All there is* |
| Drop point | where in the factory to leave it (*Storage room*, *Clean room*, *Bath bomb area*...) |
| Urgent | the warehouse sees urgent lines first |
| Note | anything the warehouse should know (*250ml*, *outside on pallets please*) |

**Add line** asks for several things at once, and **Send to warehouse** sends them. **Asked this week** below shows every request with who asked and when, and for each line whether it is *To bring*, *Delivered* (how many SKOs, by whom, when) or *Can't bring* with the warehouse's reason.

The manager and the supervisor keep the list of drop points with the **Drop points** button: add, rename, move up and down, or delete. A deleted drop point keeps its name on the requests already sent there.

## The morning materials check

The warehouse brings materials to the factory in whole boxes, not in exact amounts for the day. **Factory → Operations → Materials check** lists what the day plan still needs, so the factory checks what is there and asks the warehouse for the rest in one clear list.

Each line is one material, added up over every job of the day, with the jobs that need it (*JOaroma-0141, JOaroma-0145*). It counts only the steps not done yet: when the making is finished and only the packing is left, the line shows the boxes and labels and no longer the bottles. Mixes are made in the factory and are not on the list. Quantities come from the recipes, so a job whose recipe lists no materials needs nothing: the amber bar above the list names those jobs, so the gap in the recipe is seen.

| Column | What it means |
| --- | --- |
| Material | the material and the warehouse stock code |
| For jobs | the jobs of the day that need it |
| Needed | how many the steps still to do use up |
| At the factory | how many are in the factory location now, and how many were already asked for today |
| Check | tick **Have enough**, or type roughly how many are missing |

When a missing number is typed, the line shows what the warehouse will bring, rounded up to its boxes: 1,200 missing with 500 to a box is *bring 3 boxes (1,500)*. A red *Warehouse short* means the warehouse does not hold that many, so you know straight away.

Press **Send to warehouse**. The missing lines go to the warehouse as one request, and the request appears under **Asked this week** with each material marked *To bring*, *Delivered* or *Can't bring*. Ticking everything as enough and sending records that the check was done. A second check later in the day only adds what is still missing.

The manager or the supervisor does the check, or gives it to an operator with **Checked by** at the top. That operator then sees a reminder on the floor screen that opens the check.

## The warehouse brings the materials

In the warehouse, the **For production** card under **Action needed** on **Inventory** shows how many lines the factory is waiting for, with the urgent ones on the small badge. It opens **Inventory → For production**: every line still to bring, urgent first and then oldest, with what was asked, the drop point, who asked and when, the note, and the shelf to take it from. The picker chooses the shelf, types the SKOs brought and presses **Delivered**. When the warehouse cannot bring it, **Can't bring** asks why (*out of stock*, *ordered from supplier*) and tells the factory. **Done** lists what was brought or refused, with how long it took.

If Aiku shows fewer SKOs on the shelf than were brought, the delivery still goes through: what Aiku had moves to the factory, and the rest is marked as *not in Aiku, count it*, so the SKO gets counted.

Delivered stock moves from the shelf to the factory location. It stays stock: it is counted and seen as before, and a customer order can still pick it there when the warehouse shelves are empty, the shelves always first. Materials not used can be moved back to a shelf from the factory location's page, like any other move between locations.

When a finished job is received into stock, its materials are used up from the factory location first, using the recipe quantities, and only then from other locations. Count the factory location now and then to correct breakages and waste.

<aside class="wayfinder"><strong>Where to click in aiku</strong>
<ul>
<li><b>Plan a job for a day:</b> <b>Factory</b> → <b>To produce</b> → drop the card on <b>Assigned</b> → pick the day → <b>Plan for this day</b>.</li>
<li><b>Give a step to an operator:</b> <b>Factory</b> → <b>Operations</b> → <b>Day plan</b> → the list beside the step.</li>
<li><b>Change the order of the day:</b> type a number in <b>Order</b>.</li>
<li><b>Yesterday's unfinished job:</b> <b>Confirm for</b> the day, or <b>Take off the plan</b>.</li>
<li><b>From the board to the plan:</b> the <b>Day plan</b> link above the board.</li>
<li><b>Ask the warehouse for something:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Ask the warehouse</b> → <b>Send to warehouse</b>.</li>
<li><b>Change the drop points:</b> <b>Materials check</b> → <b>Drop points</b>.</li>
<li><b>Check the day's materials:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Have enough</b> or a missing number → <b>Send to warehouse</b>.</li>
<li><b>Give the check to an operator:</b> <b>Materials check</b> → <b>Checked by</b>.</li>
<li><b>Bring the materials (warehouse):</b> <b>Inventory</b> → <b>For production</b> → <b>Delivered</b>, or <b>Can't bring</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permissions you need</strong>
<ul>
<li>Positions are set on the employee record under Human Resources and carry the rights with them.</li>
<li>Planning a day, giving out steps, changing the order: <b>Floor supervisor</b> for the factory.</li>
<li>Proposing, changing and approving a plan, and the tablet setting: <b>Production manager</b>; a <b>Floor supervisor</b> can look at it.</li>
<li>Seeing the Day plan without changing it: <b>Foreman</b>.</li>
<li>Working a step given to you: <b>Operative</b>, on the floor screen.</li>
<li>Asking the warehouse for materials: anyone who sees the factory's Operations.</li>
<li>The materials check and the drop points: <b>Floor supervisor</b>; the check also by the operator it was given to.</li>
<li>Bringing materials to the factory: a warehouse position that works in the warehouse.</li>
</ul>
</aside>
