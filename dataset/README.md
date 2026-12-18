# Dataset: Airline Passenger Satisfaction

| | |
|---|---|
| **Source** | Kaggle, *Airline Passenger Satisfaction* (T. J. Klein), <https://www.kaggle.com/datasets/teejmahal20/airline-passenger-satisfaction> |
| **File** | `train.csv` (12 MB, committed in full because it is under the 100 MB limit) |
| **Rows / columns** | 103,904 passengers × 25 columns (1 unnamed index, `id`, 22 features, 1 target) |
| **Task** | Binary classification: `satisfied` vs `neutral or dissatisfied` |
| **Class balance** | 58,879 neutral or dissatisfied (56.7 %) / 45,025 satisfied (43.3 %) |
| **Missing values** | `Arrival Delay in Minutes`: 310 rows (0.30 %). The model imputes the median. |

## Files

| File | Purpose |
|---|---|
| `train.csv` | Full research dataset used to train and evaluate the model |
| `sample_inputs.csv` | One held-out row in model input format (used to build `ml-service/test_payload.json`) |
| `scripts/build_catalog.py` | Builds `backend-php/data/records.csv`, the 200-row class-balanced record catalog served by the PHP API |

## Data dictionary

| # | Column | Type | Values / range | Description |
|---|---|---|---|---|
| – | *(unnamed)* | int | 0 – 103,903 | Row index from the original export. Dropped. |
| – | `id` | int | unique | Passenger identifier. Not a model feature. Used as the record id in the PHP catalog. |
| 1 | `Gender` | categorical | Male (51,177), Female (52,727) | Passenger gender |
| 2 | `Customer Type` | categorical | Loyal Customer (84,923), disloyal Customer (18,981) | Loyalty status |
| 3 | `Age` | numeric | 7 – 85 (mean 39.4) | Passenger age in years. The API rejects ages below 7. |
| 4 | `Type of Travel` | categorical | Business travel (71,655), Personal Travel (32,249) | Purpose of the flight |
| 5 | `Class` | categorical | Business (49,665), Eco (46,745), Eco Plus (7,494) | Travel class |
| 6 | `Flight Distance` | numeric | 31 – 4,983 miles (mean 1,189) | Flight distance |
| 7 | `Inflight wifi service` | rating | 0 – 5 | Satisfaction with in-flight Wi-Fi |
| 8 | `Departure/Arrival time convenient` | rating | 0 – 5 | Convenience of departure/arrival times |
| 9 | `Ease of Online booking` | rating | 0 – 5 | Online booking experience |
| 10 | `Gate location` | rating | 0 – 5 | Gate location |
| 11 | `Food and drink` | rating | 0 – 5 | Food and drink |
| 12 | `Online boarding` | rating | 0 – 5 | Online boarding |
| 13 | `Seat comfort` | rating | 0 – 5 | Seat comfort |
| 14 | `Inflight entertainment` | rating | 0 – 5 | In-flight entertainment |
| 15 | `On-board service` | rating | 0 – 5 | On-board service |
| 16 | `Leg room service` | rating | 0 – 5 | Leg room |
| 17 | `Baggage handling` | rating | 0 – 5 | Baggage handling |
| 18 | `Checkin service` | rating | 0 – 5 | Check-in service |
| 19 | `Inflight service` | rating | 0 – 5 | In-flight service |
| 20 | `Cleanliness` | rating | 0 – 5 | Cleanliness |
| 21 | `Departure Delay in Minutes` | numeric | 0 – 1,592 (mean 14.8) | Departure delay |
| 22 | `Arrival Delay in Minutes` | numeric | 0 – 1,584 (mean 15.2), 310 missing | Arrival delay |
| – | `satisfaction` | target | satisfied / neutral or dissatisfied | Label. Encoded as 1 = satisfied, 0 = neutral or dissatisfied. |

Rating columns use 1 = poor … 5 = excellent, and **0 = not applicable / not rated**.

## Preprocessing (as implemented in `ml-service/train_model.py`)

1. Drop the unnamed index column and `id`.
2. Encode the target: `satisfied` → 1, everything else → 0.
3. Split 80/20 into train/test with a random (non-stratified) split (`random_state=42`), giving 20,781 test passengers.
4. Numeric columns: median imputation, then standard scaling.
5. Categorical columns: one-hot encoding (`handle_unknown="ignore"`), then scaling.
6. Model: `HistGradientBoostingClassifier(max_iter=300, learning_rate=0.08, max_depth=12, random_state=42)`.

The fitted pipeline, feature order and label map are saved together in
`ml-service/models/model_bundle.joblib`, so inference uses exactly the training preprocessing.

## Reproduce

```sh
python ml-service/train_model.py          # retrain -> ml-service/models/model_bundle.joblib
python ml-service/build_insights.py       # counterfactual insights (about 6 min)
python dataset/scripts/build_catalog.py   # PHP record catalog (200 rows)
```
